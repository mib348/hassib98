<?php

namespace App\Http\Controllers;

use App\Models\Locations;
use App\Models\OrderDetailsForRpi;
use App\Models\Stores;
use App\Models\User;
use Carbon\Carbon;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Http\Client\Response as S3Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Osiset\ShopifyApp\Exceptions\InvalidShopDomainException;

/*
|--------------------------------------------------------------------------
| OrderDetailsForRpiController
|--------------------------------------------------------------------------
|
| Handles two concerns:
| 1) WEB: Admin page that displays existing order-level fulfillments in the Shopify
|    admin panel (or standalone via UUID). Follows the same display($uuid)
|    pattern used by KitchenController and DriverController.
| 2) API: CRUD endpoints for Raspberry Pi devices to POST new pickup data
|    and GET existing records.
|
*/

class OrderDetailsForRpiController extends Controller
{
    // Fridge photos in the popup are sent as a smaller copy: at most this many
    // pixels on the longest side, saved as a JPEG of this quality (the same
    // size and quality the drivers' photos use). See smallerPhoto().
    private const PHOTO_MAX_SIDE = 1280;
    private const PHOTO_JPEG_QUALITY = 75;

    /**
     * Resource index — disabled, just like KitchenController.
     * All web access goes through display($uuid) instead.
     */
    public function index()
    {
        abort(403, 'Access Denied');
    }

    /**
     * Main web view — mirrors the KitchenController::display() pattern.
     *
     * How it works:
     * - "ADMIN" uuid  → shows ALL active locations' fulfillments
     * - Store uuid     → shows only that store's locations' fulfillments
     * - No uuid        → 403 forbidden (no anonymous access)
     *
     * The view uses conditional layout: if ?menu=1 is present, it renders
     * inside the Shopify admin shell; otherwise it renders standalone
     * with a dark navbar (for direct RPI/kiosk access).
     *
     * @param string|null $uuid Either 'ADMIN' or a store's UUID
     */
    public function display($uuid = null)
    {
        $title = '';

        // No UUID provided → block access (same guard as kitchen/drivers)
        if (empty($uuid)) {
            abort(403, 'Access Denied');
        }

        if ($uuid == 'ADMIN') {
            // ADMIN mode: fetch all active store locations (excluding system locations)
            $title = 'ADMIN';

            $arrLocations = Locations::where('is_active', 'Y')
                ->whereNotIn('name', ['Additional Inventory', 'Default Menu', 'Delivery'])
                ->orderBy('name', 'ASC')
                ->get();
        } else {
            // Store-specific mode: verify store exists and is active
            $arrStore = Stores::where('uuid', $uuid)->first();

            if (!$arrStore || $arrStore->is_active == 'N') {
                abort(403, 'Access Denied');
            }

            $title = $arrStore->name;

            // Only fetch locations that belong to this specific store
            $arrLocations = Locations::where('is_active', 'Y')
                ->whereNotIn('name', ['Additional Inventory', 'Default Menu', 'Delivery'])
                ->whereIn('name', function ($query) use ($uuid) {
                    $query->select('location')
                          ->from('store_locations')
                          ->where('store_id', function ($subQuery) use ($uuid) {
                              $subQuery->select('id')
                                       ->from('stores')
                                       ->where('uuid', $uuid);
                          });
                })
                ->orderBy('name', 'ASC')
                ->get();
        }

        // The initial request only renders the table shell. DataTables asks this
        // same, authorized URL for one page at a time by sending its draw number.
        // Fulfillments are the production pickup source; the separate device API
        // below continues to read/write its original RPI table without changes.
        if (request()->has('draw')) {
            return $this->fulfillmentPage(request(), $arrLocations->pluck('name')->all());
        }
        // A "View" click in the Image before / Image after columns asks this
        // same, authorized URL for one photo (photo_stage=pre|post). It gets
        // the photo itself (or a small JSON "no photo" answer), never the page.
        if (request()->has('photo_stage')) {
            return $this->photoImage(request(), $arrLocations->pluck('name')->all());
        }

        return view('order_details_for_rpi', ['title' => $title]);
    }

    private function fulfillmentPage(Request $request, array $locationNames)
    {
        // Never accept DataTables' unbounded "all rows" length or client-supplied
        // SQL column names. Invalid request shapes return 422 instead of reaching
        // the query builder; unsupported display-column sorting uses the default.
        // The table has 6 columns, numbered 0 (Order) to 5 (Image after), so a
        // higher column number can never come from the real page and is refused.
        $input = $request->validate([
            'draw' => 'required|integer|min:0|max:2147483647',
            'start' => 'sometimes|integer|min:0|max:2147483647',
            'length' => 'sometimes|integer|in:5,10,20,50',
            'search' => 'sometimes|array',
            'search.value' => 'nullable|string|max:200',
            'order' => 'sometimes|array|max:2',
            'order.*' => 'array',
            'order.*.column' => 'sometimes|integer|min:0|max:5',
            'order.*.dir' => 'sometimes|in:asc,desc',
        ]);

        $query = DB::table('fulfillments')->whereIn('location', $locationNames);
        $total = (clone $query)->count();
        $search = trim($input['search']['value'] ?? '');
        if ($search !== '') {
            // Group every search condition inside the already-authorized location
            // scope. The builder binds user text as a value, never as SQL syntax.
            // Only the values the table shows as text are searched (order number,
            // location, scheduled pickup date), so a match is always visible in
            // its row. Hidden device details (status, items...) are not searched.
            $query->where(function ($searchQuery) use ($search) {
                foreach (['order', 'location', 'pick-up-date'] as $column) {
                    $searchQuery->orWhere($column, 'like', '%'.$search.'%');
                }
                // The table displays ISO dates even for old DD-MM-YYYY values.
                // Searching either verified format should find both stored forms.
                $normalizedDate = $this->pickupDate($search);
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/D', $normalizedDate)) {
                    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $normalizedDate);
                    if ($date !== false && $date->format('Y-m-d') === $normalizedDate) {
                        $searchQuery->orWhere('pick-up-date', $date->format('d-m-Y'))
                            ->orWhere('pick-up-date', $date->format('Y-m-d'));
                    }
                }
            });
        }
        $filtered = (clone $query)->count();
        // DataTables sends the POSITION of the clicked column header. This maps
        // each sortable position to the database column behind it:
        //   0 = Order, 1 = Location, 2 = Scheduled pickup date,
        //   3 = Timestamp QR code scan (stored as created_at, see qrCodeScanTime()).
        // Positions 4 and 5 (the image links) cannot be sorted.
        $sortColumns = [0 => 'order', 1 => 'location', 2 => 'pick-up-date', 3 => 'created_at'];
        $sorts = [];
        foreach ($input['order'] ?? [] as $sort) {
            if (! isset($sort['column'], $sortColumns[$sort['column']])) {
                $sorts = [];
                break;
            }
            $sorts[(int) $sort['column']] ??= $sort['dir'] ?? 'desc';
        }
        // Default order is scheduled date, then the numeric order number. A
        // date-header click keeps the same order-number tie-breaker unless the
        // client explicitly requests a direction for that second column.
        $sorts = $sorts ?: [2 => 'desc', 0 => 'desc'];
        if (isset($sorts[2]) && ! isset($sorts[0])) {
            $sorts[0] = 'desc';
        }
        // Read only the database columns the table needs: the order (number +
        // Shopify id for the link), location, pickup date, the QR scan time
        // (created_at) and the two image fields.
        $query->select([
            'id', 'order_id', 'location', 'order', 'pick-up-date',
            'image-before', 'image-after', 'created_at',
        ]);
        foreach ($sorts as $column => $direction) {
            if ($column === 2) {
                $query->orderByRaw($this->pickupDateSortExpression().' '.$direction);
            } else {
                $query->orderBy($sortColumns[$column], $direction);
            }
        }
        $rows = $query->orderBy('id', 'desc')
            ->offset((int) ($input['start'] ?? 0))->limit((int) ($input['length'] ?? 10))->get();

        $shopifyOrdersUrl = $rows->isEmpty() ? null : $this->shopifyOrdersUrl();
        $data = $rows->map(function ($row) use ($shopifyOrdersUrl) {
            $beforeImages = $this->reportedValues($row->{'image-before'});
            $afterImages = $this->reportedValues($row->{'image-after'});
            // Keep the real Shopify ID as decimal text, never substitute the
            // displayed order number or round an imprecise floating-point ID.
            $orderId = is_int($row->order_id) || is_string($row->order_id) ? (string) $row->order_id : '';

            // One table row. The keys follow the column order the client asked
            // for: Order, Location, Scheduled pickup date, Timestamp QR code
            // scan, Image before, Image after. The *_image_urls lists hold the
            // browser address of each image (null when it cannot be shown) and
            // line up position-by-position with before_images / after_images.
            return [
                'order_number' => $row->order,
                'shopify_order_url' => $shopifyOrdersUrl !== null && preg_match('/\A[1-9][0-9]*\z/', $orderId)
                    ? $shopifyOrdersUrl.$orderId : null,
                'location' => $row->location,
                'scheduled_pickup_date' => $this->pickupDate($row->{'pick-up-date'}),
                'qr_code_scanned_at' => $this->qrCodeScanTime($row->created_at),
                'before_images' => $beforeImages,
                'after_images' => $afterImages,
                'before_image_urls' => array_map(fn ($reference) => $this->publicImageUrl($reference), $beforeImages),
                'after_image_urls' => array_map(fn ($reference) => $this->publicImageUrl($reference), $afterImages),
            ];
        });

        return response()->json([
            'draw' => (int) $input['draw'],
            'recordsTotal' => $total,
            'recordsFiltered' => $filtered,
            'data' => $data,
        ]);
    }

    private function publicImageUrl(string $reference): ?string
    {
        // Preserve database references separately. This only produces browser
        // URLs; it never searches for files or reads private storage contents.
        if (trim($reference) === '' || preg_match('/[\x00-\x1f\x7f]/', $reference)) {
            return null;
        }
        if (preg_match('~\Ahttps?://~i', $reference)) {
            $parts = parse_url($reference);
            if (! filter_var($reference, FILTER_VALIDATE_URL) || isset($parts['user']) || isset($parts['pass']) || str_contains($reference, '\\')) {
                return null;
            }

            return $reference;
        }
        $path = str_replace('\\', '/', $reference);
        if (str_starts_with($path, '//')) {
            return null;
        }

        // Decode existing segment escapes exactly once, then encode the final
        // public-disk path. Reject encoded separators, nested escapes and dot
        // segments so an encoded traversal cannot become a different path later.
        $decoded = rawurldecode($path);
        if (preg_match('/%(?:2f|5c)/i', $path) || preg_match('/%[0-9a-f]{2}/i', $decoded)
            || preg_match('/[\x00-\x1f\x7f]/', $decoded) || preg_match('~(?:\A|/)\.{1,2}(?:/|\z)~', $decoded)) {
            return null;
        }
        $path = $decoded;
        $root = rtrim(str_replace('\\', '/', (string) config('filesystems.disks.public.root')), '/');
        $rootPrefix = $root.'/';
        $insideRoot = $root !== '' && (preg_match('~\A[a-z]:/~i', $root)
            ? strncasecmp($path, $rootPrefix, strlen($rootPrefix)) === 0
            : str_starts_with($path, $rootPrefix));
        if ($insideRoot) {
            // An absolute filesystem path is usable only under this configured
            // public disk, with a directory boundary after the root name.
            $path = substr($path, strlen($rootPrefix));
        } else {
            if (str_starts_with(ltrim($path, '/'), 'storage/app/')
                && ! str_starts_with(ltrim($path, '/'), 'storage/app/public/')) {
                return null;
            }
            foreach (['/storage/app/public/', 'storage/app/public/', '/storage/', 'storage/', 'public/'] as $prefix) {
                if (str_starts_with($path, $prefix)) {
                    $path = substr($path, strlen($prefix));
                    break;
                }
            }
        }
        // Remaining leading slashes/drive letters/schemes identify unknown
        // absolute or executable references, rather than public-disk filenames.
        if ($path === '' || str_starts_with($path, '/') || str_contains($path, ':')) {
            return null;
        }
        $segments = explode('/', $path);
        if (in_array('', $segments, true)) {
            return null;
        }

        return Storage::disk('public')->url(implode('/', array_map('rawurlencode', $segments)));
    }

    private function shopifyOrdersUrl(): ?string
    {
        // Reuse the shop selection used by existing operational controllers.
        // Resolve it once per table page; this only reads the local shop record,
        // makes no Shopify API call and never trusts a shop from query input.
        $shop = Auth::user() ?? User::find(env('db_shop_id', 1));
        if ($shop === null) {
            return null;
        }
        try {
            $domain = $shop->getDomain()->toNative();
        } catch (InvalidShopDomainException $exception) {
            return null;
        }
        if (! is_string($domain) || ! preg_match('/\A[a-z0-9](?:[a-z0-9-]{0,61}[a-z0-9])?\.myshopify\.com\z/', $domain)) {
            return null;
        }

        return 'https://'.$domain.'/admin/orders/';
    }

    private function pickupDateSortExpression(): string
    {
        // Both production MySQL and test SQLite support these string/arithmetic
        // operations. Build a numeric YYYYMMDD key in SQL so pagination happens
        // after chronological sorting, even when the two date formats are mixed.
        // The column is fixed and grammar-quoted; request text never enters SQL.
        $column = DB::connection()->getQueryGrammar()->wrap('pick-up-date');
        $iso = "SUBSTR($column, 5, 1) = '-' AND SUBSTR($column, 8, 1) = '-'";
        $dayFirst = "SUBSTR($column, 3, 1) = '-' AND SUBSTR($column, 6, 1) = '-'";
        $year = "(CASE WHEN $iso THEN SUBSTR($column, 1, 4) ELSE SUBSTR($column, 7, 4) END + 0)";
        $month = "(CASE WHEN $iso THEN SUBSTR($column, 6, 2) ELSE SUBSTR($column, 4, 2) END + 0)";
        $day = "(CASE WHEN $iso THEN SUBSTR($column, 9, 2) ELSE SUBSTR($column, 1, 2) END + 0)";
        $nonDigits = $column;
        foreach (range(0, 9) as $digit) {
            $nonDigits = "REPLACE($nonDigits, '$digit', '')";
        }
        // Reject unknown text, missing dates and impossible calendar dates. NULL
        // sorts after valid keys in descending order without altering displayed
        // raw values. Leap-year checks avoid rolling 29 February into March.
        $maximumDay = "CASE WHEN $month IN (4, 6, 9, 11) THEN 30 WHEN $month = 2 THEN "
            ."CASE WHEN $year % 4 = 0 AND ($year % 100 <> 0 OR $year % 400 = 0) THEN 29 ELSE 28 END ELSE 31 END";

        return "CASE WHEN LENGTH($column) = 10 AND LENGTH($nonDigits) = 2 AND $nonDigits = '--' "
            ."AND (($iso) OR ($dayFirst)) AND $year BETWEEN 1 AND 9999 AND $month BETWEEN 1 AND 12 "
            ."AND $day BETWEEN 1 AND ($maximumDay) THEN $year * 10000 + $month * 100 + $day ELSE NULL END";
    }

    private function pickupDate($value): ?string
    {
        if ($value === null || trim((string) $value) === '') {
            return null;
        }
        if (str_contains($value, "\0")) {
            return $value;
        }

        // Exact round trips reject PHP's date rollover (for example 31 February).
        // Unknown formats remain visible as reported instead of being guessed.
        foreach (['d-m-Y', 'Y-m-d'] as $format) {
            $date = \DateTimeImmutable::createFromFormat('!'.$format, $value);
            if ($date !== false && $date->format($format) === $value) {
                return $date->format('Y-m-d');
            }
        }

        return $value;
    }

    private function reportedValues($value): array
    {
        if ($value === null || trim((string) $value) === '') {
            return [];
        }

        // Historical rows mix JSON lists, JSON scalars and plain strings. Read
        // raw database values to avoid a model cast silently discarding legacy
        // text. Each field remains its own list; indexes are not pickup events.
        $decoded = json_decode((string) $value, false, 512, JSON_BIGINT_AS_STRING);
        if (json_last_error() !== JSON_ERROR_NONE) {
            return [(string) $value];
        }
        if ($decoded === null || $decoded === '' || $decoded === []) {
            return [];
        }

        return array_map(function ($entry) {
            return is_string($entry) ? $entry : json_encode($entry, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        }, is_array($decoded) ? $decoded : [$decoded]);
    }

    /**
     * Value for the "Timestamp QR code scan" column.
     *
     * WHAT IT IS: the moment the server saved this order's pickup record.
     * The customer scans the order's QR code at the fridge, the fridge's
     * Raspberry Pi sends an "orders/fulfilled" MQTT message for that order,
     * and MqttSubscribe saves it straight away as a `fulfillments` row. So the
     * row's created_at is the QR code scan time as the server knows it
     * (normally only seconds after the real scan). It is the same value the
     * old "Recorded" column showed. Current fridges send no scan time of their
     * own, so this is the only scan time that exists for every row.
     *
     * WHY CONVERT: Laravel writes created_at in the app timezone (UTC), but
     * the admin reads local time. It is converted to the business timezone the
     * Pi order sync already uses (config mqtt-client.order_sync.timezone).
     *
     * A value that cannot be read as a date is shown unchanged instead of
     * guessing (the same rule pickupDate() follows).
     */
    private function qrCodeScanTime($recordedAt): ?string
    {
        if ($recordedAt === null || trim((string) $recordedAt) === '') {
            return null;
        }

        try {
            return Carbon::parse($recordedAt, config('app.timezone'))
                ->setTimezone(config('mqtt-client.order_sync.timezone', 'Europe/Berlin'))
                ->format('Y-m-d H:i:s');
        } catch (InvalidFormatException) {
            return (string) $recordedAt;
        }
    }

    /**
     * The photo for one "View" click in the Image before / Image after columns.
     *
     * WHERE THE PHOTOS ARE: each fridge (Raspberry Pi) uploads its photos to a
     * private Amazon S3 bucket run by the fridge developer, named
     * "<location>/<stage>_<order number>_<YYYYMMDDHHMMSS>.jpg", for example
     * "Alphasights 20457/pre_97531_20261216124730.jpg". Stage "pre" = photo
     * before the pickup, "post" = after it; the 14 digits are the time on the
     * fridge's clock when the photo was taken.
     *
     * WHAT HAPPENS (only on a click, nothing is pre-loaded):
     * 1. Only an order this page itself lists (same locations as the table)
     *    is accepted, so the address cannot be used to look at other fridges.
     * 2. S3 is asked for that order's photos of this stage, and the newest one
     *    is taken (the names end in the photo time, so the highest is newest).
     *    A name must start with "<location>/<stage>_<order number>_": the "_"
     *    after the number means order 8273 can never get order 82735's photo.
     * 3. THIS server downloads the photo and sends it on, so the browser never
     *    has to reach Amazon itself. A camera photo is about 2.5 MB (2592x1944),
     *    so by default a smaller copy (see smallerPhoto(), about 10x smaller)
     *    is sent, which opens quickly. With photo_original=1 the untouched
     *    camera photo is sent ("Open original size" button in the popup).
     *    The X-Photo-Taken header carries the photo time for the caption.
     *
     * Answers: 200 the JPEG; 404 no photo (or order not listed here); 422
     * invalid values; 503 the RPI_PHOTOS_* .env settings are missing; 502 S3
     * could not be reached or refused the request.
     */
    private function photoImage(Request $request, array $locationNames)
    {
        $input = $request->validate([
            'photo_stage' => 'required|in:pre,post',
            'photo_order' => 'required|integer|min:1',
            'photo_location' => 'required|string|max:128',
            'photo_original' => 'sometimes|boolean',
        ]);
        // The location's exact spelling comes from the stored row (the fridge
        // reported it), because S3 folder names are case-sensitive.
        $location = DB::table('fulfillments')
            ->whereIn('location', $locationNames)
            ->where('location', $input['photo_location'])
            ->where('order', $input['photo_order'])
            ->value('location');
        if ($location === null) {
            return response()->json(['message' => 'No photo available.'], 404);
        }

        $s3 = config('services.rpi_photos');
        if (empty($s3['key']) || empty($s3['secret']) || empty($s3['region']) || empty($s3['bucket'])) {
            Log::warning('RPI photos: the RPI_PHOTOS_* S3 settings are missing in .env.');

            return response()->json(['message' => 'Photo storage is not configured.'], 503);
        }

        $prefix = $location.'/'.$input['photo_stage'].'_'.(int) $input['photo_order'].'_';
        $key = null;
        $download = null;
        try {
            $keys = $this->s3PhotoKeys($s3, $prefix);
            if ($keys === []) {
                return response()->json(['message' => 'No photo available.'], 404);
            }
            if ($keys !== null) {
                $key = max($keys);
                $download = $this->s3Get($s3, '/'.$key);
            }
        } catch (ConnectionException) {
            $download = null;
        }
        if ($download === null || ! $download->successful()) {
            // Never log the access key or a signature, only what was looked up.
            Log::warning('RPI photos: S3 could not be reached or refused the request.', ['prefix' => $prefix]);

            return response()->json(['message' => 'Photo storage could not be reached.'], 502);
        }

        $photo = $request->boolean('photo_original') ? $download->body() : $this->smallerPhoto($download->body());
        // Private browser cache for 10 minutes: reopening the same photo is
        // instant, and nothing is kept on this server.
        $headers = ['Content-Type' => 'image/jpeg', 'Cache-Control' => 'private, max-age=600'];
        // "...20260929144952.jpg" -> "2026-09-29 14:49:52" (the fridge's clock).
        if (preg_match('/(\d{4})(\d{2})(\d{2})(\d{2})(\d{2})(\d{2})\.jpe?g\z/i', $key, $time)) {
            $headers['X-Photo-Taken'] = "{$time[1]}-{$time[2]}-{$time[3]} {$time[4]}:{$time[5]}:{$time[6]}";
        }

        return response($photo, 200, $headers);
    }

    /**
     * Names ("keys") of the .jpg/.jpeg photos in the bucket that start with
     * $prefix, or null when S3 refuses or fails (e.g. 403 wrong access key).
     * This is S3's "ListObjectsV2" call, the same one the fridge developer's
     * Python sample uses. One call returns up to 1000 names, far more than
     * one order ever has.
     */
    private function s3PhotoKeys(array $s3, string $prefix): ?array
    {
        $response = $this->s3Get($s3, '/', ['list-type' => '2', 'max-keys' => '1000', 'prefix' => $prefix]);
        if (! $response->successful()) {
            return null;
        }
        $list = simplexml_load_string($response->body(), 'SimpleXMLElement', LIBXML_NONET);
        if ($list === false) {
            return null;
        }

        $keys = [];
        foreach ($list->Contents as $object) {
            $key = (string) $object->Key;
            // S3 already returns only names with this prefix; checking it here
            // too keeps the rule visible in this code: only this exact order's
            // (and stage's and fridge's) .jpg/.jpeg photos are ever used.
            if (str_starts_with($key, $prefix) && preg_match('/\.jpe?g\z/i', $key)) {
                $keys[] = $key;
            }
        }

        return $keys;
    }

    /**
     * One signed GET request to the bucket: a photo list (path "/" plus the
     * list query) or one photo download (path "/<photo name>"). Up to 3
     * tries, 300 ms apart, but only when the connection drops or S3 has a
     * temporary server error (5xx), like the AWS SDK's own retries; a refusal
     * (e.g. 403 wrong key) is returned at once. Throws ConnectionException
     * when every try lost the connection.
     */
    private function s3Get(array $s3, string $path, array $query = []): S3Response
    {
        $host = $this->s3Host($s3);
        $amzDate = Carbon::now('UTC')->format('Ymd\THis\Z');
        // A GET request has no body; S3 wants the SHA-256 of that empty body.
        $payloadHash = hash('sha256', '');
        $headers = ['x-amz-content-sha256' => $payloadHash, 'x-amz-date' => $amzDate];
        $signature = $this->s3Signature($s3['secret'], $s3['region'], $amzDate, $host, $path, $query, $headers, $payloadHash);

        // The path and query are passed already encoded, exactly as signed.
        return Http::connectTimeout(5)->timeout(30)
            ->retry(3, 300, fn ($exception) => $exception instanceof ConnectionException
                || ($exception instanceof RequestException && $exception->response->serverError()), throw: false)
            ->withHeaders($headers + [
                'Authorization' => 'AWS4-HMAC-SHA256 Credential='.$s3['key'].'/'.substr($amzDate, 0, 8).'/'.$s3['region']
                    .'/s3/aws4_request, SignedHeaders=host;x-amz-content-sha256;x-amz-date, Signature='.$signature,
            ])->get('https://'.$host.$this->s3CanonicalPath($path).($query === [] ? '' : '?'.$this->s3CanonicalQuery($query)));
    }

    /**
     * A smaller copy of a camera photo for the popup: at most PHOTO_MAX_SIDE
     * pixels on its longest side, saved as a JPEG of PHOTO_JPEG_QUALITY. It is
     * built the same way as the drivers' photos (DriverController::
     * optimizeDriverImage), kept here so this page does not depend on the
     * drivers page. A photo that is already small is never enlarged; if PHP's
     * GD image functions are missing or the photo cannot be read, the
     * original is sent unchanged.
     */
    private function smallerPhoto(string $photo): string
    {
        $source = function_exists('imagecreatefromstring') ? @imagecreatefromstring($photo) : false;
        if (! $source) {
            return $photo;
        }
        $width = imagesx($source);
        $height = imagesy($source);
        $scale = self::PHOTO_MAX_SIDE / max($width, $height);
        if ($scale >= 1) {
            return $photo;
        }
        $smaller = imagescale($source, max(1, (int) round($width * $scale)), max(1, (int) round($height * $scale)), IMG_BICUBIC);
        if (! $smaller) {
            return $photo;
        }
        ob_start();
        $saved = imagejpeg($smaller, null, self::PHOTO_JPEG_QUALITY);
        $bytes = ob_get_clean();

        return $saved && $bytes !== '' ? $bytes : $photo;
    }

    /**
     * The bucket's address on its REGIONAL S3 host. (On the global host
     * bucket.s3.amazonaws.com, S3 sends signed requests to us-east-1, which
     * rejects them, as the fridge developer's sample notes.)
     */
    private function s3Host(array $s3): string
    {
        return $s3['bucket'].'.s3.'.$s3['region'].'.amazonaws.com';
    }

    /**
     * A photo name as an address path: every part is %-encoded once (a space
     * becomes %20) and the "/" between folder and file stays as it is.
     */
    private function s3CanonicalPath(string $path): string
    {
        return implode('/', array_map('rawurlencode', explode('/', $path)));
    }

    /**
     * Query string in AWS's exact signing format: names sorted, names and
     * values %-encoded (RFC 3986: a space is %20, never "+").
     */
    private function s3CanonicalQuery(array $query): string
    {
        ksort($query, SORT_STRING);

        return implode('&', array_map(fn ($name, $value) => rawurlencode($name).'='.rawurlencode((string) $value), array_keys($query), $query));
    }

    /**
     * AWS "Signature Version 4" for one GET request to S3. This is what the
     * AWS SDK does internally, written out here so the app needs no extra
     * package: S3 recalculates the same signature with its copy of the
     * secret key and only answers when both match.
     *
     * 1. "Canonical request": the request written in AWS's fixed format.
     * 2. "String to sign": its SHA-256 plus the time and the scope
     *    (date/region/s3/aws4_request).
     * 3. Signing key: the secret key HMAC-chained with date, region, service.
     * 4. Signature = HMAC-SHA256(signing key, string to sign), as hex.
     */
    private function s3Signature(string $secret, string $region, string $amzDate, string $host, string $path, array $query, array $headers, string $payloadHash): string
    {
        // Signed headers: lowercase names, sorted, always including the host.
        $headers['host'] = $host;
        ksort($headers, SORT_STRING);
        $canonicalHeaders = '';
        foreach ($headers as $name => $value) {
            $canonicalHeaders .= $name.':'.trim($value)."\n";
        }
        $canonicalRequest = implode("\n", [
            'GET',
            $this->s3CanonicalPath($path),
            $this->s3CanonicalQuery($query),
            $canonicalHeaders,
            implode(';', array_keys($headers)),
            $payloadHash,
        ]);

        $date = substr($amzDate, 0, 8);
        $stringToSign = implode("\n", [
            'AWS4-HMAC-SHA256',
            $amzDate,
            $date.'/'.$region.'/s3/aws4_request',
            hash('sha256', $canonicalRequest),
        ]);
        $signingKey = 'AWS4'.$secret;
        foreach ([$date, $region, 's3', 'aws4_request'] as $part) {
            $signingKey = hash_hmac('sha256', $part, $signingKey, true);
        }

        return hash_hmac('sha256', $stringToSign, $signingKey);
    }

    /*
    |----------------------------------------------------------------------
    | API Endpoints — used by Raspberry Pi devices
    |----------------------------------------------------------------------
    */

    /**
     * API: Store a new RPI order-detail record.
     *
     * Accepts JSON from the RPI, maps camelCase field "openTime" to
     * snake_case "open_time" (the RPI firmware sends camelCase), then
     * creates the record and returns it as JSON.
     *
     * POST /api/order_details_for_rpi
     */
    public function apiStore(Request $request)
    {
        // Validate incoming RPI payload — key identifiers are required
        $validated = $request->validate([
            'order_id'       => 'required|integer',
            'order_number'   => 'required|integer',
            'order_quantity' => 'required|integer',
            'opening_count'  => 'nullable|array',
            'closing_count'  => 'nullable|array',
            'openTime'       => 'nullable|integer',       // camelCase from RPI firmware
            'pre_img_name'   => 'nullable|string|max:255',
            'post_img_name'  => 'nullable|string|max:255',
            'current_date'   => 'nullable|date',
            'pickup_date'    => 'nullable|date',
            'order_location' => 'required|string|max:255',
            'metafields'     => 'nullable|array',
        ]);

        // Map RPI's camelCase "openTime" → database snake_case "open_time"
        $record = OrderDetailsForRpi::create([
            'order_id'       => $validated['order_id'] ?? null,
            'order_number'   => $validated['order_number'] ?? null,
            'order_quantity' => $validated['order_quantity'] ?? null,
            'opening_count'  => $validated['opening_count'] ?? null,
            'closing_count'  => $validated['closing_count'] ?? null,
            'open_time'      => $validated['openTime'] ?? null,
            'pre_img_name'   => $validated['pre_img_name'] ?? null,
            'post_img_name'  => $validated['post_img_name'] ?? null,
            'current_date'   => $validated['current_date'] ?? null,
            'pickup_date'    => $validated['pickup_date'] ?? null,
            'order_location' => $validated['order_location'] ?? null,
            'metafields'     => $validated['metafields'] ?? null,
        ]);

        return response()->json([
            'success' => true,
            'data'    => $record,
        ], 201);
    }

    /**
     * API: List RPI order-detail records with optional filters.
     *
     * Supports filtering by:
     * - ?order_location=Standort+1  → only records from that location
     * - ?order_id=123               → only records with that order_id
     *
     * GET /api/order_details_for_rpi
     */
    public function apiIndex(Request $request)
    {
        $query = OrderDetailsForRpi::query();

        // Optional filter: narrow results to a specific store location
        if ($request->has('order_location')) {
            $query->where('order_location', $request->input('order_location'));
        }

        // Optional filter: narrow results to a specific Shopify order ID
        if ($request->has('order_id')) {
            $query->where('order_id', $request->input('order_id'));
        }

        // Return newest records first
        $records = $query->orderBy('id', 'desc')->get();

        return response()->json([
            'success' => true,
            'data'    => $records,
        ]);
    }

    /**
     * API: Get a single RPI order-detail record by its primary key.
     *
     * GET /api/order_details_for_rpi/{id}
     */
    public function apiShow($id)
    {
        $record = OrderDetailsForRpi::findOrFail($id);

        return response()->json([
            'success' => true,
            'data'    => $record,
        ]);
    }

    /**
     * API: Update an existing RPI order-detail record.
     *
     * Looks up the record by matching order_id (or order_number) + order_location,
     * then updates only the fields that are sent in the request body.
     * This lets the RPI update a record without knowing the database primary key —
     * it just sends the same order_id + location combo it used when creating.
     *
     * PUT /api/order_details_for_rpi
     */
    public function apiUpdate(Request $request)
    {
        // Validate — need at least one identifier (order_id or order_number) + location
        $validated = $request->validate([
            'order_id'       => 'nullable|integer',
            'order_number'   => 'nullable|integer',
            'order_quantity' => 'nullable|integer',
            'opening_count'  => 'nullable|array',
            'closing_count'  => 'nullable|array',
            'openTime'       => 'nullable|integer',
            'pre_img_name'   => 'nullable|string|max:255',
            'post_img_name'  => 'nullable|string|max:255',
            'current_date'   => 'nullable|date',
            'pickup_date'    => 'nullable|date',
            'order_location' => 'required|string|max:255',
            'metafields'     => 'nullable|array',
        ]);

        // Build query to find the record by order_id or order_number + location
        $query = OrderDetailsForRpi::where('order_location', $validated['order_location']);

        if (!empty($validated['order_id'])) {
            $query->where('order_id', $validated['order_id']);
        } elseif (!empty($validated['order_number'])) {
            $query->where('order_number', $validated['order_number']);
        } else {
            // Must provide at least order_id or order_number to identify the record
            return response()->json([
                'success' => false,
                'message' => 'Either order_id or order_number is required.',
            ], 422);
        }

        $record = $query->first();

        if (!$record) {
            return response()->json([
                'success' => false,
                'message' => 'Record not found.',
            ], 404);
        }

        // Build array of only the fields that were sent, so we don't overwrite with nulls
        $updateData = [];
        if ($request->has('order_id'))       $updateData['order_id']       = $validated['order_id'];
        if ($request->has('order_number'))    $updateData['order_number']   = $validated['order_number'];
        if ($request->has('order_quantity'))  $updateData['order_quantity'] = $validated['order_quantity'];
        if ($request->has('opening_count'))   $updateData['opening_count']  = $validated['opening_count'];
        if ($request->has('closing_count'))   $updateData['closing_count']  = $validated['closing_count'];
        if ($request->has('openTime'))        $updateData['open_time']      = $validated['openTime'];
        if ($request->has('pre_img_name'))    $updateData['pre_img_name']   = $validated['pre_img_name'];
        if ($request->has('post_img_name'))   $updateData['post_img_name']  = $validated['post_img_name'];
        if ($request->has('current_date'))    $updateData['current_date']   = $validated['current_date'];
        if ($request->has('pickup_date'))     $updateData['pickup_date']    = $validated['pickup_date'];
        if ($request->has('order_location'))  $updateData['order_location'] = $validated['order_location'];
        if ($request->has('metafields'))      $updateData['metafields']     = $validated['metafields'];

        $record->update($updateData);

        return response()->json([
            'success' => true,
            'data'    => $record->fresh(),
        ]);
    }

    /*
    |----------------------------------------------------------------------
    | Empty resource stubs (required by Route::resource but unused)
    |----------------------------------------------------------------------
    */

    public function create()
    {
        //
    }

    public function store(Request $request)
    {
        //
    }

    public function show($id)
    {
        //
    }

    public function edit($id)
    {
        //
    }

    public function update(Request $request, $id)
    {
        //
    }

    public function destroy($id)
    {
        //
    }
}
