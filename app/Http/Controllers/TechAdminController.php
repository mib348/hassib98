<?php

namespace App\Http\Controllers;

use App\Helpers\MqttHelper;
use App\Models\Locations;
use App\Models\PiStatus;
use App\Models\StoreLocations;
use App\Support\MasterAdmin;
use Assert\AssertionFailedException;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Osiset\ShopifyApp\Objects\Values\SessionToken;

class TechAdminController extends Controller
{
    /**
     * Pi heartbeats are expected every 10 seconds.
     * A device is offline only after more than two expected heartbeat periods.
     * At exactly 20 seconds it is still online; at 21 seconds it is offline.
     */
    private const STALE_AFTER_SECONDS = 20;

    /**
     * "Offline 7+ days" filter: a location counts as LONG offline when its Pi is
     * offline and Laravel last heard from it more than 7 days ago.
     * Why last_seen_at: the MQTT subscriber stamps it with "now" on EVERY status
     * message, including the broker's "offline" last-will. A silent Pi sends
     * nothing, so last_seen_at stays at the moment it went quiet = offline since.
     * Short internet hiccups (hours, a day) therefore never reach this filter.
     */
    private const LONG_OFFLINE_AFTER_SECONDS = 7 * 24 * 60 * 60;

    private const DEVICE_COMMANDS = [
        'test_internet_connection',
        'restart_device',
        'open_door',
        'close_door',
    ];

    /**
     * PASSWORD GATE for every Tech Admin data/command endpoint.
     *
     * Tech Admin shares Master Admin's password and signed-in session
     * (MasterAdmin::authenticated checks the password fingerprint and the expiry).
     * Without that session, the status list, Check PI, single-device commands and
     * the bulk commands (open/close every door, restart every device) must not run,
     * so they answer "401 sign-in required" BEFORE any MQTT message is sent.
     *
     * The page itself (index) is excluded here on purpose: instead of a bare 401 it
     * renders the sign-in form, exactly like the Master Admin page does.
     */
    public function __construct()
    {
        $this->middleware(function (Request $request, Closure $next) {
            return $this->hasAccess($request)
                ? $next($request)
                : response()->json(['message' => 'Tech Admin sign-in is required.'], 401);
        })->except('index');
    }

    /**
     * Two ways in, depending on WHERE the page is open:
     *
     * 1. Inside the Shopify admin (embedded app). The browser blocks our session
     *    cookie there (it is a third-party cookie inside admin.shopify.com's
     *    iframe), so a password sign-in can never stick. Instead the page's jQuery
     *    and fetch calls already carry "Authorization: Bearer <Shopify session
     *    token>" (see partials/app_navigation). That token is signed by Shopify
     *    with this app's secret and only exists for someone logged in to the
     *    store's Shopify admin, so a VALID token is the access proof here.
     *    When a Bearer token is present it is the ONLY thing that counts: an
     *    invalid/expired one is refused even if a password session exists.
     *
     * 2. Everywhere else (direct URL, Master Admin shell): the shared Master Admin
     *    password session, checked by MasterAdmin::authenticated().
     */
    private function hasAccess(Request $request): bool
    {
        $token = $request->bearerToken();
        if ($token === null) {
            return MasterAdmin::authenticated($request);
        }

        try {
            // Verifies the signature (app secret), audience/shop and expiry;
            // throws if anything is wrong.
            SessionToken::fromNative($token);

            return true;
        } catch (AssertionFailedException) {
            return false;
        }
    }

    /**
     * Render the embedded Shopify admin page shell.
     *
     * The table body is filled by the JSON polling endpoint so the initial
     * page stays small and follows the same admin-page pattern as other views.
     *
     * "authenticated" tells the view whether to show the real page (signed in)
     * or only the password form (not signed in / session expired / password changed).
     */
    public function index(Request $request)
    {
        return view('tech_admin', [
            'authenticated' => MasterAdmin::authenticated($request),
        ]);
    }

    /**
     * Return the current status row for every active non-system location.
     *
     * This endpoint is intentionally simple JSON so the frontend can poll it
     * on a short interval without needing a browser-side MQTT connection.
     */
    public function statuses(): JsonResponse
    {
        return response()->json([
            'data' => $this->buildStatusRows(),
            'meta' => [
                'generated_at' => Carbon::now('Europe/Berlin')->toIso8601String(),
                'stale_after_seconds' => self::STALE_AFTER_SECONDS,
            ],
        ]);
    }

    /**
     * Publish the original lightweight health-check request.
     *
     * This endpoint intentionally stays separate from test_internet_connection:
     * a response check should not consume the data required by a speed test.
     */
    public function checkPi(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'location' => 'required|string|max:255',
        ]);

        $location = $this->activeLocation(trim($validated['location']));
        $locationSlug = MqttHelper::locationToTopicSlug((string) $location->name);
        $storeName = $this->resolveStoreNameByLocation((string) $location->name);
        $existingStatus = PiStatus::query()
            ->where('location_slug', $locationSlug)
            ->first();

        $previousLastSeenAt = $existingStatus?->last_seen_at instanceof CarbonInterface
            ? $existingStatus->last_seen_at->copy()
            : null;

        $published = MqttHelper::publishPiCheck((string) $location->name, [
            'requested_at' => Carbon::now('Europe/Berlin')->toIso8601String(),
        ]);
        $latestStatus = $existingStatus;

        if ($published) {
            $latestStatus = $this->waitForUpdatedPiStatus($locationSlug, $previousLastSeenAt) ?? $existingStatus;
        }

        $piReplied = $published
            && $latestStatus instanceof PiStatus
            && $this->isFresherPiStatus($latestStatus, $previousLastSeenAt);

        return response()->json([
            'message' => $published ? 'PI check requested.' : 'PI check publish failed.',
            'data' => [
                'location' => (string) $location->name,
                'location_slug' => $locationSlug,
                'topic' => MqttHelper::piCheckTopic((string) $location->name),
                'event' => 'pi.check',
                'published' => $published,
                'pi_replied' => $piReplied,
                'latest_row' => $this->buildStatusRow($location, $latestStatus, $storeName),
            ],
            'meta' => [
                'generated_at' => Carbon::now('Europe/Berlin')->toIso8601String(),
                'stale_after_seconds' => self::STALE_AFTER_SECONDS,
            ],
        ], $published ? 200 : 500);
    }

    /**
     * Publish one of the explicitly allowed device commands.
     *
     * A successful MQTT publish only proves the broker accepted the command.
     * The endpoint separately waits for a newer stored heartbeat so the UI can
     * distinguish broker delivery from an observed response by the device.
     */
    public function command(Request $request): JsonResponse
    {
        return $this->sendDeviceCommand($request);
    }

    /**
     * The server chooses the same active locations as the status table, including
     * offline/unknown devices. Browser-supplied locations cannot narrow or expand
     * this list. Snapshot heartbeats first, dispatch all messages, then use ONE
     * twelve-second window for the entire batch instead of one wait per device.
     */
    public function commandAll(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'command' => ['required', 'string', Rule::in(['open_door', 'close_door', 'restart_device'])],
        ]);
        $rows = $this->buildStatusRows();
        if ($rows === []) {
            return response()->json(['message' => 'No eligible locations found.'], 422);
        }

        $previousStatuses = PiStatus::query()
            ->whereIn('location_slug', array_column($rows, 'location_slug'))
            ->get()->keyBy('location_slug');
        $published = MqttHelper::publishPiCommands(array_column($rows, 'location'), $validated['command']);
        $pending = [];
        foreach ($rows as $row) {
            if ($published[$row['location']]) {
                $pending[$row['location_slug']] = $previousStatuses->get($row['location_slug'])?->last_seen_at;
            }
        }

        $latestStatuses = $this->waitForUpdatedPiStatuses($pending);
        $results = [];
        // Refresh telemetry through the existing row builder. Keep the original
        // target list even if location configuration changes during the wait.
        $latestRows = collect($this->buildStatusRows())->keyBy('location');
        foreach ($rows as $row) {
            $slug = $row['location_slug'];
            $status = $latestStatuses[$slug] ?? null;
            $results[] = [
                'location' => $row['location'],
                'location_slug' => $slug,
                'topic' => MqttHelper::piCommandTopic($row['location']),
                'command' => $validated['command'],
                'published' => $published[$row['location']],
                'pi_replied' => $published[$row['location']] && $status instanceof PiStatus
                    && $this->isFresherPiStatus($status, $pending[$slug]),
                'latest_row' => $latestRows->get($row['location'], $row),
            ];
        }

        $total = count($results);
        $sent = count(array_filter($published));
        $responded = count(array_filter(array_column($results, 'pi_replied')));

        return response()->json([
            'message' => "Command sent to {$sent} of {$total} locations; fresh status received from {$responded}.",
            'data' => $results,
            'meta' => [
                'total' => $total,
                'sent' => $sent,
                'failed' => $total - $sent,
                'responded' => $responded,
                'generated_at' => Carbon::now('Europe/Berlin')->toIso8601String(),
                'stale_after_seconds' => self::STALE_AFTER_SECONDS,
            ],
        ], $sent > 0 ? 200 : 500);
    }

    /**
     * Poll all outstanding slugs together. A newer heartbeat is only evidence
     * of device activity, never proof that a door opened or a restart finished.
     * Use a monotonic clock so changing the system clock cannot extend the wait.
     * An empty batch (all publishes failed) returns immediately without polling.
     *
     * @param  array<string, CarbonInterface|null>  $previousLastSeenAt
     * @return array<string, PiStatus>
     */
    private function waitForUpdatedPiStatuses(array $previousLastSeenAt): array
    {
        $pending = $previousLastSeenAt;
        $latest = [];
        $deadline = hrtime(true) + 12000 * 1000000;
        while ($pending !== []) {
            foreach (PiStatus::query()->whereIn('location_slug', array_keys($pending))->get() as $status) {
                $slug = $status->location_slug;
                $latest[$slug] = $status;
                if ($this->isFresherPiStatus($status, $pending[$slug])) {
                    unset($pending[$slug]);
                }
            }

            $remainingMicroseconds = (int) (($deadline - hrtime(true)) / 1000);
            if ($pending === [] || $remainingMicroseconds <= 0) {
                break;
            }
            usleep(min(500000, $remainingMicroseconds));
        }

        return $latest;
    }

    private function sendDeviceCommand(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'location' => 'required|string|max:255',
            'command' => ['required', 'string', Rule::in(self::DEVICE_COMMANDS)],
        ]);

        $locationName = trim($validated['location']);
        $command = $validated['command'];

        $location = $this->activeLocation($locationName);

        $locationSlug = MqttHelper::locationToTopicSlug((string) $location->name);
        $storeName = $this->resolveStoreNameByLocation((string) $location->name);
        $existingStatus = PiStatus::query()
            ->where('location_slug', $locationSlug)
            ->first();

        $previousLastSeenAt = $existingStatus?->last_seen_at instanceof CarbonInterface
            ? $existingStatus->last_seen_at->copy()
            : null;

        $published = MqttHelper::publishPiCommand(
            (string) $location->name,
            $command,
            Carbon::now('Europe/Berlin')->toIso8601String()
        );

        $latestStatus = $existingStatus;

        if ($published) {
            $latestStatus = $this->waitForUpdatedPiStatus($locationSlug, $previousLastSeenAt) ?? $existingStatus;
        }

        // Did the Pi actually answer? "published" only proves the broker accepted
        // our device command. A real reply means the subscriber wrote a heartbeat
        // with a NEWER last_seen_at than the one we snapshotted before publishing.
        // We reuse the same freshness check the wait loop uses so the frontend can
        // tell "broker got it AND Pi is online" apart from "broker got it but the
        // Pi stayed silent" (a ~12s timeout still returns HTTP 200 with a stale row).
        $piReplied = $published
            && $latestStatus instanceof PiStatus
            && $this->isFresherPiStatus($latestStatus, $previousLastSeenAt);

        return response()->json([
            'message' => $this->deviceCommandMessage($command, $published),
            'data' => [
                'location' => (string) $location->name,
                'location_slug' => $locationSlug,
                'topic' => MqttHelper::piCommandTopic((string) $location->name),
                'command' => $command,
                'published' => $published,
                'pi_replied' => $piReplied,
                'latest_row' => $this->buildStatusRow($location, $latestStatus, $storeName),
            ],
            'meta' => [
                'generated_at' => Carbon::now('Europe/Berlin')->toIso8601String(),
                'stale_after_seconds' => self::STALE_AFTER_SECONDS,
            ],
        ], $published ? 200 : 500);
    }

    private function deviceCommandMessage(string $command, bool $published): string
    {
        $commandLabel = match ($command) {
            'restart_device' => 'Restart command',
            'open_door' => 'Open door command',
            'close_door' => 'Close door command',
            default => 'Internet test command',
        };

        return $published
            ? $commandLabel.' sent.'
            : $commandLabel.' publish failed.';
    }

    /**
     * Resolve commands only against active configured locations.
     * Keeping this lookup shared makes the legacy check and new commands apply
     * exactly the same location validation and topic-slug rules.
     */
    private function activeLocation(string $locationName): Locations
    {
        return Locations::query()
            ->where('name', $locationName)
            ->where('is_active', 'Y')
            ->firstOrFail();
    }

    /**
     * Shape the admin table rows from the current DB state.
     *
     * Location -> store comes from the existing store_locations mapping.
     * Location -> Pi row uses the same slug function already used for MQTT
     * topics so we do not invent a second matching convention.
     *
     * @return array<int, array<string, mixed>>
     */
    private function buildStatusRows(): array
    {
        $locations = Locations::query()
            ->where('is_active', 'Y')
            ->whereNotIn('name', ['Additional Inventory', 'Default Menu', 'Delivery'])
            // Tech Admin lists locations alphabetically (A to Z) by name, so a
            // location is easy to find. The table, the PI Status filter and the
            // bulk "All" commands all read this one list, so they share the order.
            ->orderBy('name')
            ->get();

        $storeNameByLocation = StoreLocations::query()
            ->leftJoin('stores', 'stores.id', '=', 'store_locations.store_id')
            ->select('store_locations.location', 'stores.name as store_name')
            ->get()
            ->pluck('store_name', 'location');

        $statusBySlug = PiStatus::query()
            ->get()
            ->keyBy('location_slug');

        return $locations
            ->map(function (Locations $location) use ($storeNameByLocation, $statusBySlug): array {
                $locationName = (string) $location->name;
                $locationSlug = MqttHelper::locationToTopicSlug($locationName);
                $status = $statusBySlug->get($locationSlug);
                $storeName = $storeNameByLocation->get($locationName);

                return $this->buildStatusRow($location, $status, $storeName);
            })
            ->values()
            ->all();
    }

    /**
     * Keep one row-shaping method for both the polling endpoint and the
     * manual-check endpoint so the table always receives the same fields.
     *
     * That avoids subtle drift where the first load and the on-demand refresh
     * would render different values for the same location.
     *
     * @return array<string, mixed>
     */
    private function buildStatusRow(Locations $location, ?PiStatus $status, ?string $storeName): array
    {
        $locationName = (string) $location->name;
        $locationSlug = MqttHelper::locationToTopicSlug($locationName);
        $payload = is_array($status?->payload) ? $status->payload : [];
        $resolvedPiStatus = $this->resolvePiStatus($status);
        $resolvedAppStatus = $this->resolveAppStatus($status);
        $lockStatus = $payload['lock_status'] ?? null;
        $doorSensorStatus = $payload['door_sensor_status'] ?? null;
        $legacyDoorStatus = $payload['door_status'] ?? null;

        return [
            'location' => $locationName,
            'location_slug' => $locationSlug,
            'store' => $storeName,
            'client_id' => $status?->client_id,
            'pi_status' => $resolvedPiStatus,
            // true = offline AND silent for more than 7 days (see LONG_OFFLINE_AFTER_SECONDS).
            // A row without any recorded time cannot prove 7 days, so it stays false.
            'long_offline' => $resolvedPiStatus === 'offline'
                && $status?->last_seen_at instanceof CarbonInterface
                && $this->isStale($status->last_seen_at, self::LONG_OFFLINE_AFTER_SECONDS),
            'app_status' => $resolvedAppStatus,
            'app_status_label' => $this->formatAppStatusLabel($resolvedAppStatus, $status?->app_version),
            'wifi_status' => $this->formatWifiStatus($payload['wifi_strength'] ?? null),
            'wifi_strength' => $payload['wifi_strength'] ?? null,
            'wifi_connected' => $payload['wifi_connected'] ?? null,
            'eth_connected' => $payload['eth_connected'] ?? null,
            'network_status' => $this->formatNetworkStatus(
                $payload['eth_connected'] ?? null,
                $payload['wifi_connected'] ?? null,
                $payload['wifi_strength'] ?? null
            ),
            'lock_status' => $this->normalizeStatusValue($lockStatus),
            'door_sensor_status' => $this->normalizeStatusValue($doorSensorStatus),
            'door_status' => $this->formatDoorStatus($lockStatus, $doorSensorStatus, $legacyDoorStatus),
            'online_since' => $this->resolveOnlineSince($status),
            'last_seen_at' => $this->formatDateTime($status?->last_seen_at),
            'heartbeat_at' => $this->formatDateTime($status?->heartbeat_at),
            'status_message' => $status?->message,
            'app_version' => $status?->app_version,
            'uptime_seconds' => $status?->uptime_seconds,
            'ip_address' => $payload['ip_address'] ?? null,
            'ram_usage' => $payload['ram_usage'] ?? null,
            'disk_usage' => $payload['disk_usage'] ?? null,
            'temperature' => $payload['temperature'] ?? null,
            'cpu_temp' => $payload['cpu_temp'] ?? null,
            'download_mbps' => $payload['download_mbps'] ?? null,
            'upload_mbps' => $payload['upload_mbps'] ?? null,
        ];
    }

    /**
     * The "store" label still comes from the existing DB mapping table rather
     * than MQTT, so the manual-check response needs a tiny lookup for the same
     * value used by the normal list endpoint.
     */
    private function resolveStoreNameByLocation(string $locationName): ?string
    {
        return StoreLocations::query()
            ->leftJoin('stores', 'stores.id', '=', 'store_locations.store_id')
            ->where('store_locations.location', $locationName)
            ->value('stores.name');
    }

    /**
     * The button should return the freshest subscriber-backed row it can get,
     * not just confirm that the publish call succeeded.
     *
     * We therefore poll the same PiStatus table the long-running subscriber
     * writes to and stop as soon as last_seen_at becomes newer than the row we
     * had before sending the check command.
     */
    private function waitForUpdatedPiStatus(
        string $locationSlug,
        ?CarbonInterface $previousLastSeenAt,
        int $timeoutMs = 12000,
        int $pollIntervalMs = 500
    ): ?PiStatus {
        $deadline = microtime(true) + ($timeoutMs / 1000);

        do {
            $status = PiStatus::query()
                ->where('location_slug', $locationSlug)
                ->first();

            if ($status !== null && $this->isFresherPiStatus($status, $previousLastSeenAt)) {
                return $status;
            }

            usleep($pollIntervalMs * 1000);
        } while (microtime(true) < $deadline);

        return PiStatus::query()
            ->where('location_slug', $locationSlug)
            ->first();
    }

    /**
     * The subscriber updates last_seen_at when Laravel actually receives the
     * heartbeat, so that column is the safest freshness signal for "live"
     * manual checks.
     */
    private function isFresherPiStatus(PiStatus $status, ?CarbonInterface $previousLastSeenAt): bool
    {
        if (! $status->last_seen_at instanceof CarbonInterface) {
            return false;
        }

        if ($previousLastSeenAt === null) {
            return true;
        }

        return $status->last_seen_at->greaterThan($previousLastSeenAt);
    }

    /**
     * Treat outdated "online" rows as offline.
     * Explicit offline rows remain offline because those are the last-will
     * states already published by the broker.
     */
    private function resolvePiStatus(?PiStatus $status): string
    {
        if ($status === null) {
            return 'unknown';
        }

        $baseStatus = strtolower((string) $status->status);

        if ($baseStatus === 'online' && $this->isStale($status->last_seen_at)) {
            return 'offline';
        }

        return $baseStatus !== '' ? $baseStatus : 'unknown';
    }

    /**
     * The app-status column is a simplified health signal for operators.
     * For v1 it follows the heartbeat freshness because that is the only
     * continuous app-level signal the backend stores today.
     */
    private function resolveAppStatus(?PiStatus $status): string
    {
        if ($status === null) {
            return 'unknown';
        }

        $piStatus = $this->resolvePiStatus($status);

        if (in_array($piStatus, ['offline', 'stale'], true)) {
            return $piStatus;
        }

        return $status->app_version ? 'online' : 'unknown';
    }

    /**
     * The client payload does not currently provide a separate "online since"
     * session-start field. For the live admin table we therefore use the most
     * recent Laravel-received heartbeat time first, because that is the value
     * that best matches the MQTT dashboard's "device is currently online" view.
     *
     * If Laravel has never recorded a last_seen_at, fall back to the Pi's own
     * timestamp so older rows still show some timing context instead of blank.
     */
    private function resolveOnlineSince(?PiStatus $status): ?string
    {
        if ($status === null) {
            return null;
        }

        if ($status->last_seen_at instanceof CarbonInterface) {
            return $this->formatDateTime($status->last_seen_at);
        }

        return $this->formatDateTime($status->heartbeat_at);
    }

    /**
     * Has more than $afterSeconds passed since $lastSeenAt?
     * Default = the 20-second heartbeat rule used everywhere; the "Offline 7+
     * days" filter passes LONG_OFFLINE_AFTER_SECONDS to reuse the same
     * Europe/Berlin time handling instead of duplicating it.
     */
    private function isStale($lastSeenAt, int $afterSeconds = self::STALE_AFTER_SECONDS): bool
    {
        if (! $lastSeenAt instanceof CarbonInterface) {
            return true;
        }

        $normalizedLastSeenAt = Carbon::createFromFormat(
            'Y-m-d H:i:s',
            $lastSeenAt->format('Y-m-d H:i:s'),
            'Europe/Berlin'
        );

        return $normalizedLastSeenAt->diffInSeconds(Carbon::now('Europe/Berlin')) > $afterSeconds;
    }

    private function formatDateTime($value): ?string
    {
        if (! $value instanceof CarbonInterface) {
            return null;
        }

        return $value->format('Y-m-d H:i:s');
    }

    private function formatWifiStatus($wifiStrength): string
    {
        if ($wifiStrength === null || $wifiStrength === '') {
            return '-';
        }

        if (is_numeric($wifiStrength)) {
            return (string) $wifiStrength.' dBm';
        }

        return trim((string) $wifiStrength);
    }

    /**
     * Show the active internet path without mislabeling an Ethernet device as
     * offline merely because its WiFi radio is disconnected.
     */
    private function formatNetworkStatus($ethConnected, $wifiConnected, $wifiStrength): string
    {
        if ($ethConnected === true) {
            return 'Ethernet';
        }

        if ($wifiConnected === true) {
            $wifiStatus = $this->formatWifiStatus($wifiStrength);

            return $wifiStatus === '-' ? 'WiFi' : "WiFi ({$wifiStatus})";
        }

        if ($ethConnected === false && $wifiConnected === false) {
            return 'Disconnected';
        }

        // Backward compatibility for older Pi clients that only sent signal
        // strength and did not yet include explicit connection booleans.
        $wifiStatus = $this->formatWifiStatus($wifiStrength);

        return $wifiStatus === '-' ? '-' : "WiFi ({$wifiStatus})";
    }

    /**
     * The client now sends two door-related signals:
     * - lock_status: "locked" or "unlocked"
     * - door_sensor_status: "opened" or "closed"
     *
     * The table still has one door column, so we collapse both values into
     * a short operator-facing label while keeping backward compatibility with
     * older payloads that only sent one legacy door_status field.
     */
    private function formatDoorStatus($lockStatus, $doorSensorStatus, $legacyDoorStatus): string
    {
        $normalizedLockStatus = $this->normalizeStatusValue($lockStatus);
        $normalizedDoorSensorStatus = $this->normalizeStatusValue($doorSensorStatus);

        if ($normalizedLockStatus !== null && $normalizedDoorSensorStatus !== null) {
            return $normalizedLockStatus.' / '.$normalizedDoorSensorStatus;
        }

        if ($normalizedLockStatus !== null) {
            return $normalizedLockStatus;
        }

        if ($normalizedDoorSensorStatus !== null) {
            return $normalizedDoorSensorStatus;
        }

        $normalizedLegacyDoorStatus = $this->normalizeStatusValue($legacyDoorStatus);

        return $normalizedLegacyDoorStatus ?? '-';
    }

    /**
     * Status strings in Pi payloads are optional and sometimes blank. This
     * helper gives the controller one consistent normalization rule for those
     * simple string fields before we decide how to render them.
     */
    private function normalizeStatusValue($value): ?string
    {
        $normalized = trim((string) ($value ?? ''));

        return $normalized !== '' ? $normalized : null;
    }

    private function formatAppStatusLabel(string $appStatus, ?string $appVersion): string
    {
        $normalizedVersion = trim((string) ($appVersion ?? ''));

        if ($normalizedVersion === '') {
            return ucfirst($appStatus);
        }

        return ucfirst($appStatus).' ('.$normalizedVersion.')';
    }
}
