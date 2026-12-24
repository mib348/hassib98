<?php

namespace App\Http\Controllers;

use App\Models\LocationProductsTable;
use App\Models\Locations;
use App\Models\PersonalNotepad;
use App\Models\Products;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class LocationProductsTableController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $shop = Auth::user(); // Ensure you have a way to authenticate and set the current shop.
        if (!isset($shop) || !$shop) {
            $shop = User::find(env('db_shop_id', 1));
        }
        $api = $shop->api(); // Get the API instance for the shop.

        // Fetch products from Shopify API using GraphQL
        // Query retrieves active products with their ID, title, and status
        // Using GraphQL provides more efficient data fetching compared to REST
        $graphqlQuery = <<<'GRAPHQL'
        {
            products(first: 250, query: "status:active") {
                edges {
                    node {
                        id
                        legacyResourceId
                        title
                        status
                    }
                }
                pageInfo {
                    hasNextPage
                    endCursor
                }
            }
        }
        GRAPHQL;

        $productsResponse = $api->graph($graphqlQuery);
        
        // Transform GraphQL response to match REST API format for backward compatibility
        // Extracts product data from GraphQL edges structure and converts to simple array
        $arrProducts = [];
        if (isset($productsResponse['body']['data']['products']['edges'])) {
            foreach ($productsResponse['body']['data']['products']['edges'] as $edge) {
                $node = $edge['node'];
                $arrProducts[] = [
                    'id' => $node['legacyResourceId'],
                    'title' => $node['title'],
                    'status' => strtolower($node['status'])
                ];
            }
        }

        $arrLocations = Locations::orderBy('name', 'asc')->get();
        $personal_notepad = PersonalNotepad::select('note')->where('key', 'LOCATION_PRODUCTS')->first();

        // echo json_encode($arrProducts);exit;
// dd($arrProducts, $arrLocations);

        return view('location_products', [
            'arrProducts' => $arrProducts,
            'arrLocations' => $arrLocations,
            'personal_notepad' => optional($personal_notepad)->note
        ]);
    }

    /**
     * Show a fast reset screen for today's immediate inventory.
     * This view is intentionally small and action-focused so large weekday-holiday
     * cleanups can be done in one pass without opening each location manually.
     */
    public function quickSet()
    {
        $todayContext = $this->getTodayContext();
        $locations = $this->getQuickSetLocationsQuery()->get(['id', 'name']);

        return view('location_products_quick_set', [
            'rows' => $this->buildQuickSetRowsWithYesterday($locations, $todayContext),
            'todayDate' => $todayContext['date'],
            'todayDay' => $todayContext['day'],
            'yesterdayDate' => $this->getYesterdayDate($todayContext),
        ]);
    }

    /**
     * Delete only today's OR only yesterday's immediate inventory for one quick-set
     * location, or for every quick-set location when no location is supplied (Delete All).
     * Delete All skips the locations whose "Exclude" switch is on.
     * "inventory_day" picks the day; without it the action means today, as before.
     *
     * We do not reuse store() here because store() replaces the full location
     * schedule for the inventory type, which would wipe other weekdays too.
     */
    public function resetTodayImmediateInventory(Request $request)
    {
        $validated = $request->validate([
            'location' => ['nullable', 'string'],
            'inventory_day' => ['nullable', 'in:today,yesterday'],
        ]);

        $todayContext = $this->getTodayContext();
        $yesterdayDate = $this->getYesterdayDate($todayContext);

        // Everything below works on this ONE date, so the other day is never touched.
        $inventoryDay = $validated['inventory_day'] ?? 'today';
        $isYesterday = $inventoryDay === 'yesterday';
        $targetDate = $isYesterday ? $yesterdayDate : $todayContext['date'];

        $locationsQuery = $this->getQuickSetLocationsQuery();

        if (!empty($validated['location'])) {
            // One row's own delete button: this location was picked on purpose, so Exclude does not block it.
            $locationsQuery->where('name', $validated['location']);
        } else {
            // Delete All: leave out every location whose Exclude switch is on. The saved switches are read
            // here on the server, so an excluded location stays safe whatever the browser sends.
            $locationsQuery->whereNotIn('id', PersonalNotepad::getQuickSetExcludedLocationIds());
        }

        $locations = $locationsQuery->get(['name']);

        if ($locations->isEmpty()) {
            return response()->json([
                'message' => empty($validated['location'])
                    ? 'Nothing was deleted, because every location is excluded from Delete All.'
                    : 'The selected location is not available in Location Products Quick Set.',
            ], 404);
        }

        $locationNames = $locations->pluck('name')->all();

        // Delete All checks the products of ALL quick-set locations (excluded ones too), like the table does.
        // Otherwise stock of a product that is only scheduled at an excluded location would be left behind.
        // This list only says which products to check: entries are removed for $locationNames alone.
        $productLocationNames = empty($validated['location'])
            ? $this->getQuickSetLocationsQuery()->pluck('name')->all()
            : $locationNames;

        $affectedProductIds = LocationProductsTable::query()
            ->whereIn('location', $productLocationNames)
            ->where('inventory_type', 'immediate')
            // Yesterday: check products of every weekday, see buildQuickSetRows() for the reason.
            ->when(!$isYesterday, fn ($query) => $query->where('day', $todayContext['day']))
            ->pluck('product_id')
            ->unique()
            ->values()
            ->all();

        if (!empty($affectedProductIds)) {
            try {
                // location_products_tables is the normal weekday schedule. Quick Set
                // only removes the live Shopify entries of the chosen date (today or
                // yesterday) so next week stays normal.
                $this->syncImmediateInventoryRemovalForToday(
                    $locationNames,
                    $targetDate,
                    $affectedProductIds
                );
            } catch (\Throwable $exception) {
                Log::error("Error resetting {$inventoryDay} immediate inventory: " . $exception->getMessage(), [
                    'location' => $validated['location'] ?? null,
                    'date' => $targetDate,
                ]);

                // DomainException = Shopify did not save it, see batchUpdateMetafields(): show that reason.
                return response()->json([
                    'message' => $exception instanceof \DomainException
                        ? $exception->getMessage()
                        : "Unable to delete {$inventoryDay} immediate inventory right now.",
                ], 500);
            }
        }

        $allQuickSetLocations = $this->getQuickSetLocationsQuery()->get(['id', 'name']);
        $message = empty($affectedProductIds)
            ? "No immediate inventory was found for the selected quick-set scope {$inventoryDay}."
            : ucfirst($inventoryDay) . ' immediate inventory was deleted successfully.';

        return response()->json([
            'message' => $message,
            'date' => $todayContext['date'],
            'day' => $todayContext['day'],
            'yesterday_date' => $yesterdayDate,
            'affected_locations' => $locationNames,
            'rows' => $this->buildQuickSetRowsWithYesterday($allQuickSetLocations, $todayContext),
        ]);
    }

    public function store(Request $request)
    {
        $shop = Auth::user() ?? User::find(env('db_shop_id', 1));
        $api = $shop->api();

        $location = $request->input('strFilterLocation');
        $daysToUpdate = is_array($request->input('day')) ? $request->input('day') : [];
        $productIdsByDay = $this->normalizePostedDayMatrix($request->input('nProductId'));
        $quantitiesByDay = $this->normalizePostedDayMatrix($request->input('nQuantity'));
        $inventoryType = $request->input('inventory_type', 'immediate');

        // Determine metafield key based on inventory_type
        // Maps each inventory type to its corresponding Shopify metafield key
        // - 'preorder' uses 'preorder_inventory' metafield
        // - 'snacks_and_drinks' uses 'snacks_and_drinks' metafield
        // - 'immediate' (default) uses 'json' metafield
        if ($inventoryType === 'preorder') {
            $metafieldKey = 'preorder_inventory';
        } elseif ($inventoryType === 'snacks_and_drinks') {
            $metafieldKey = 'snacks_and_drinks';
        } else {
            $metafieldKey = 'json';
        }

        // Collect all product IDs to update
        $productIds = [];
        foreach ($daysToUpdate as $day) {
            $dayProductIds = $productIdsByDay[$day] ?? [];
            foreach (array_filter($dayProductIds) as $productId) {
                $productIds[] = $productId;
            }
        }

        // if(count($productIds) > 0){

            DB::beginTransaction();

            try {
                // Delete existing entries for this location
                LocationProductsTable::where('location', $location)
                    ->where('inventory_type', $inventoryType)
                    ->delete();

                // Prepare new entries
                $newEntries = [];
                foreach ($daysToUpdate as $day) {
                    $dayProductIds = $productIdsByDay[$day] ?? [];
                    $dayQuantities = $quantitiesByDay[$day] ?? [];

                    foreach (array_filter($dayProductIds) as $index => $productId) {
                        $quantity = $dayQuantities[$index] ?? null;
                        if ($quantity !== null && $quantity > 0) {
                            $newEntries[] = [
                                'product_id' => $productId,
                                'location' => $location,
                                'day' => $day,
                                'quantity' => $quantity,
                                'inventory_type' => $inventoryType,
                                'created_at' => now(),
                                'updated_at' => now(),
                            ];
                        }
                    }
                }

                if (!empty($newEntries)) {
                    LocationProductsTable::insert($newEntries);
                }

                $productIds = array_unique($productIds);

                $metafieldMutations = [];

                if(count($productIds) > 0){
                    // Fetch existing metafields for all products in a single GraphQL query
                    $existingMetafields = $this->fetchExistingMetafields($api, $productIds, $metafieldKey);


                    // Prepare metafield updates for updated products
                    $i = 0;
                    foreach ($productIds as $productId) {
                        $currentMetafield = $existingMetafields[$productId] ?? null;
                        $existingValue = $currentMetafield['value'] ?? '[]';
                        $existingData = $this->decodeMetafieldValue($existingValue);

                        $updatedData = $this->prepareMetafieldValue($productId, $location, $daysToUpdate, $inventoryType, $existingData);

                        $metafieldMutations[] = [
                            'ownerId' => "gid://shopify/Product/" . $productId,
                            'namespace' => 'custom',
                            'key' => $metafieldKey,
                            'value' => json_encode($updatedData),
                            'type' => 'json',
                        ];
                        $i++;
                    }
                }

                // Fetch all products in the location to determine removed products
                $allProductIds = Products::where('status', 'active')->pluck('product_id')
                ->toArray();

                $removedProductIds = array_diff($allProductIds, $productIds);

                if(count($removedProductIds) > 0){
                    // Clean up metafields for removed products
                    $removedMetafields = $this->fetchExistingMetafields($api, $removedProductIds, $metafieldKey);
                    foreach ($removedProductIds as $removedProductId) {
                        $currentMetafield = $removedMetafields[$removedProductId] ?? null;
                        if ($currentMetafield) {
                            $existingValue = $currentMetafield['value'] ?? '[]';
                            $existingData = $this->decodeMetafieldValue($existingValue);

                            // Ensure $existingData is an array before filtering
                            if (is_array($existingData)) {
                                // Remove the location from the metafield data
                                $cleanedData = array_filter($existingData, function ($value) use ($location) {
                                    // Ensure $value is a string before exploding
                                    if (is_string($value)) {
                                        [$entryLocation] = explode(':', $value);
                                        return $entryLocation !== $location;
                                    }
                                    return false;
                                });

                                $metafieldMutations[] = [
                                    'ownerId' => "gid://shopify/Product/" . $removedProductId,
                                    'namespace' => 'custom',
                                    'key' => $metafieldKey,
                                    'value' => json_encode(array_values($cleanedData)),
                                    'type' => 'json',
                                ];
                            }
                        }
                    }
                }

                // Update "available_on" metafield for all products
                $availableOnMutations = [];
                foreach ($productIds as $productId) {
                    $availableDays = $this->fetchAvailableDays($productId);
                    $availableOnMutations[] = [
                        'productId' => $productId,
                        'availableDays' => json_encode($availableDays),
                    ];
                }

                if (!empty($availableOnMutations)) {
                    $arrAvailableOnMetafields = $this->buildUpdateAvailableOnMetafields($api, $availableOnMutations);
                    $metafieldMutations = array_merge($metafieldMutations, $arrAvailableOnMetafields);
                }



                // Split mutations into chunks of 25 to comply with Shopify's limit
                $chunks = array_chunk($metafieldMutations, 25);
                foreach ($chunks as $chunk) {
                    $this->batchUpdateMetafields($api, $chunk);
                }

                DB::commit();

                return response()->json(['message' => 'Location Products Data Saved Successfully']);
            } catch (\Throwable $e) {
                DB::rollBack();
                Log::error("Error in store method: " . $e->getMessage(), [
                    'location' => $location,
                    'inventory_type' => $inventoryType,
                ]);
                // DomainException = Shopify did not save it, see batchUpdateMetafields(): show that reason.
                return response()->json([
                    'message' => $e instanceof \DomainException ? $e->getMessage() : 'An error occurred while saving data',
                ], 500);
            }
        // }
        // else{
        //     abort(403, 'No product selected');
        // }

    }


    /**
     * Fetch existing metafields for a list of products.
     *
     * @param \Osiset\ShopifyApp\Objects\Shop $api
     * @param array $productIds
     * @param string $metafieldKey
     * @return array
     */
    protected function fetchExistingMetafields($api, array $productIds, string $metafieldKey)
    {
        if (empty($productIds)) {
            return [];
        }

        // GraphQL query to fetch metafields for multiple products
        $productQueries = [];
        foreach ($productIds as $index => $productId) {
            $alias = "product_{$index}";
            $productQueries[] = "
                {$alias}: product(id: \"gid://shopify/Product/{$productId}\") {
                    id
                    metafield(namespace: \"custom\", key: \"{$metafieldKey}\") {
                        id
                        value
                    }
                }
            ";
        }

        $query = "
            {
                " . implode("\n", $productQueries) . "
            }
        ";

        $response = $api->graph($query);

        $existingMetafields = [];

        // Shopify API responses can be arrays, ResponseAccess objects, or an
        // unexpected scalar body. Normalize before reading offsets so a bad
        // response shape cannot crash the Location Products save request.
        $bodyArray = [];
        try {
            if (isset($response['body'])) {
                $normalizedBody = is_string($response['body'])
                    ? json_decode($response['body'], true)
                    : json_decode(json_encode($response['body']), true);

                if (is_array($normalizedBody)) {
                    $bodyArray = $normalizedBody;
                }
            }
        } catch (\Throwable $exception) {
            Log::warning('Location Products metafields response could not be normalized', [
                'metafield_key' => $metafieldKey,
                'product_ids' => $productIds,
                'error' => $exception->getMessage(),
            ]);
        }

        $dataNode = $bodyArray['data']
            ?? ($bodyArray['container']['data'] ?? null)
            ?? ($response['data'] ?? null);

        if (!is_array($dataNode)) {
            Log::warning('Location Products metafields response missing data node', [
                'metafield_key' => $metafieldKey,
                'product_ids' => $productIds,
                'body_type' => isset($response['body']) ? gettype($response['body']) : 'missing',
            ]);

            throw new \UnexpectedValueException('Shopify metafields response missing data node.');
        }

        foreach ($dataNode as $key => $productData) {
            if (!is_array($productData) || strpos((string) $key, 'product_') !== 0 || empty($productData['id'])) {
                continue;
            }

            $nProductId = null;
            if (preg_match('/Product\/(\d+)/', $productData['id'], $matches)) {
                $nProductId = $matches[1];
            }

            if (!$nProductId) {
                continue;
            }

            $metafield = $productData['metafield'] ?? null;
            if (!is_array($metafield) || !array_key_exists('value', $metafield)) {
                continue;
            }

            $existingMetafields[$nProductId] = [
                'id' => $nProductId,
                'metafield_id' => $metafield['id'] ?? null,
                'value' => $metafield['value'],
            ];
        }


        return $existingMetafields;
    }

    protected function decodeMetafieldValue($value): array
    {
        if (is_array($value)) {
            return $value;
        }

        if (!is_string($value) || trim($value) === '') {
            return [];
        }

        $decodedValue = json_decode($value, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decodedValue)) {
            return $decodedValue;
        }

        // Keep a raw legacy value instead of dropping it during a save.
        return [$value];
    }

    /**
     * jQuery can post nested day rows as either arrays or single scalar values
     * depending on how many inputs survived in a row. Converting everything to a
     * day => array structure here keeps the save flow stable for brand-new or sparse
     * location setups before we start indexing by weekday.
     */
    protected function normalizePostedDayMatrix($value): array
    {
        if (!is_array($value)) {
            return [];
        }

        $normalized = [];
        foreach ($value as $day => $entries) {
            if (is_array($entries)) {
                $normalized[$day] = $entries;
                continue;
            }

            if ($entries === null || $entries === '') {
                $normalized[$day] = [];
                continue;
            }

            $normalized[$day] = [$entries];
        }

        return $normalized;
    }

    /**
     * Prepare the metafield value based on location, days, and inventory type.
     *
     * @param int $productId
     * @param string $location
     * @param array $daysToUpdate
     * @param string $inventoryType
     * @return string
     */
    protected function prepareMetafieldValue($productId, $location, $daysToUpdate, $inventoryType, $existingData)
    {

        // Parse the existing data into a structured array
        $parsedData = [];
        foreach ($existingData as $entry) {
            // Expected Shopify JSON entries look like "Location:dd-mm-YYYY:qty".
            // Malformed values are skipped so one bad legacy entry cannot block
            // saving the current location's preorder inventory.
            if (!is_string($entry)) {
                continue;
            }

            $entryParts = explode(':', $entry);
            if (count($entryParts) !== 3) {
                continue;
            }

            [$entryLocation, $entryDate, $entryQuantity] = $entryParts;
            $parsedData[$entryLocation][$entryDate] = $entryQuantity;
        }



        // Add or update the data for the current location and days
        foreach ($daysToUpdate as $day) {
            $today = strtotime('today');
            for ($i = 0; $i < 7; $i++) {
                $newDate = date('d-m-Y', strtotime("+{$i} days", $today));
                if (date('l', strtotime($newDate)) === $day) {
                    // Fetch the quantity for this product, location, and day
                    $quantity = $this->fetchQuantityForDay($productId, $day, $location, $inventoryType);
                    if ($quantity !== null && $quantity > 0) {
                        $parsedData[$location][$newDate] = $quantity;
                    }
					else
                        unset($parsedData[$location][$newDate]);
                }
            }
        }

        // Reformat the data back into the required string format
        $formattedData = [];
        foreach ($parsedData as $entryLocation => $dates) {
            foreach ($dates as $entryDate => $entryQuantity) {
                $formattedData[] = "{$entryLocation}:{$entryDate}:{$entryQuantity}";
            }
        }
        return $formattedData;
    }

    protected function fetchQuantityForDay($productId, $day, $location, $inventoryType)
    {
        return LocationProductsTable::where('product_id', $productId)
            ->where('location', $location)
            ->where('day', $day)
            ->where('inventory_type', $inventoryType)
            ->value('quantity');
    }


    /**
     * Batch update or create metafields using GraphQL.
     *
     * @param \Osiset\ShopifyApp\Objects\Shop $api
     * @param array $mutations
     * @param string $metafieldKey
     * @return void
     * @throws \DomainException when Shopify did not save the change. Its message is written for the admin,
     *                          so the callers show it on the page. Other exceptions stay hidden behind a general text.
     */
    protected function batchUpdateMetafields($api, array $metafieldsToSet)
	{
		// Prepare the metafields array for the mutation
		// Each entry in $metafieldsToSet should look like:
		// [
		//   'ownerId' => 'gid://shopify/Product/xxx',
		//   'namespace' => 'custom',
		//   'key' => $metafieldKey,
		//   'type' => 'json',
		//   'value' => $newValue,
		// ]



		$mutation = <<<'GRAPHQL'
						mutation metafieldsSet($metafields: [MetafieldsSetInput!]!) {
							metafieldsSet(metafields: $metafields) {
								metafields {
									id
									namespace
									key
									value
									type
								}
								userErrors {
									field
									message
								}
							}
						}
						GRAPHQL;

		$variables = [
			'metafields' => $metafieldsToSet,
		];

		$response = $api->graph($mutation, $variables);

		// Shopify's answer is inside $response['body'] as a ResponseAccess object.
		// json_encode + json_decode turns that object into a plain array.
		$body = json_decode(json_encode($response['body'] ?? null), true);
		$data = $body['data']['metafieldsSet'] ?? null;

		// No answer about our save (too many requests at once, access refused, Shopify down):
		// we cannot know that it was saved, so it must not look like a success.
		if (!$data) {
			Log::error("No response for metafieldsSet mutation", [
				'status' => $response['status'] ?? null,
				'errors' => $response['errors'] ?? null,
				'body' => $body,
			]);

			throw new \DomainException('Shopify did not confirm the change, so it may be incomplete. Please try again.');
		}

		// userErrors is Shopify's list of reasons why it refused the save (empty list = saved).
		// Shopify saves one call completely or not at all: one wrong product stops all products of this call.
		if (!empty($data['userErrors'])) {
			Log::error("Metafield set errors: " . json_encode($data['userErrors']));

			// "field" is the path to the refused entry, e.g. ['metafields', '3', 'ownerId'] = entry 3 of the list
			// we sent. Its ownerId ends with the product id, which gives the product name for the message.
			$userError = $data['userErrors'][0];
			$ownerId = $metafieldsToSet[$userError['field'][1] ?? null]['ownerId'] ?? '';
			$productTitle = Products::where('product_id', basename($ownerId))->value('title');

			throw new \DomainException(
				'Shopify rejected the change' . ($productTitle ? " for \"{$productTitle}\"" : '')
				. ': ' . rtrim($userError['message'], '.') . '. The change may be incomplete. Please check this and try again.'
			);
		}
	}


    /**
     * Batch update "available_on" metafields using GraphQL.
     *
     * @param \Osiset\ShopifyApp\Objects\Shop $api
     * @param array $mutations
     * @return void
     */
	protected function buildUpdateAvailableOnMetafields($api, array $mutations)
	{
		// Prepare the metafields array for the mutation
		// Each entry in $mutations should look like:
		// [
		//   'productId' => 'gid://shopify/Product/xxx',
		//   'availableDays' => '["Monday", "Tuesday", "Wednesday"]',
		// ]
		$metafieldsToSet = [];
		foreach ($mutations as $mutation) {
			$metafieldsToSet[] = [
				'ownerId' => "gid://shopify/Product/{$mutation['productId']}",
				'namespace' => 'custom',
				'key' => 'available_on',
				'type' => 'list.single_line_text_field', // Or adjust the type if it's not JSON
				'value' => $mutation['availableDays'],
			];
		}

		return $metafieldsToSet;


		$mutation = <<<'GRAPHQL'
					mutation metafieldsSet($metafields: [MetafieldsSetInput!]!) {
						metafieldsSet(metafields: $metafields) {
							metafields {
								id
								namespace
								key
								value
								type
							}
							userErrors {
								field
								message
							}
						}
					}
					GRAPHQL;

			$variables = [
				'metafields' => $metafieldsToSet,
			];

			$response = $api->graph($mutation, $variables);

			// Handle response and log errors or successes
			$data = $response['data']['metafieldsSet'] ?? null;
			if ($data) {
				if (!empty($data['userErrors'])) {
					Log::error("Metafield set errors: " . json_encode($data['userErrors']));
				} else {
					foreach ($data['metafields'] as $mf) {
						Log::info("Metafield 'available_on' updated/created: " . json_encode($mf));
					}
				}
			} else {
				Log::error("No response for metafieldsSet mutation");
			}
	}

    /**
     * Remove location and day info from metafields for products not in the current update set.
     *
     * @param \Osiset\ShopifyApp\Objects\Shop $api
     * @param array $allProductIds
     * @param string $location
     * @param array $daysToUpdate
     * @param string $inventoryType
     * @return void
     */
    protected function cleanUpOtherProductsMetafields($api, array $allProductIds, string $location, array $daysToUpdate, string $inventoryType)
    {
        // Identify products not in the current update set
        $excludedProductIds = DB::table('location_products_tables')
            ->where('location', $location)
            ->whereIn('day', $daysToUpdate)
            ->where('inventory_type', $inventoryType)
            ->pluck('product_id')
            ->toArray();

        $productsToClean = array_diff($allProductIds, $excludedProductIds);

        if (empty($productsToClean)) {
            return;
        }

        // Fetch existing metafields for these products
        $metafieldKey = ($inventoryType === 'preorder') ? 'preorder_inventory' : 'json';
        $existingMetafields = $this->fetchExistingMetafields($api, $productsToClean, $metafieldKey);

        // Prepare metafield clean-up mutations
        $metafieldMutations = [];
        foreach ($productsToClean as $productId) {
            $currentMetafield = $existingMetafields[$productId] ?? null;
            if ($currentMetafield) {
                // Parse existing metafield value
                $existingValues = json_decode($currentMetafield['value'], true) ?? [];
                $filteredValues = array_filter($existingValues, function ($value) use ($location, $daysToUpdate) {
                    [$valueLocation, $valueDate, $valueQuantity] = explode(':', $value);
                    return !($valueLocation === $location && in_array(date('l', strtotime($valueDate)), $daysToUpdate));
                });

                // Re-encode the filtered values
                $updatedValue = json_encode(array_values($filteredValues));

                // Add to mutations if there's a change
                if ($updatedValue !== $currentMetafield['value']) {
                    $metafieldMutations[] = [
                        'id' => $currentMetafield['id'],
                        'value' => $updatedValue,
                    ];
                }
            }
        }

        // Execute batch metafield mutations via GraphQL
        if (!empty($metafieldMutations)) {
            $this->batchUpdateMetafields($api, $metafieldMutations, $metafieldKey);
        }
    }

    /**
     * Fetch available days for a product.
     *
     * @param int $productId
     * @return array
     */
    public function fetchAvailableDays($productId)
    {
        $days = DB::table('location_products_tables')
            ->where('product_id', $productId)
			->whereNotNull('day')
            // Include all three inventory types when fetching available days
            // This ensures the 'available_on' metafield reflects product availability across all inventory types
            ->whereIn('inventory_type', ['immediate', 'preorder', 'snacks_and_drinks'])
            ->distinct()
            ->pluck('day')
            ->toArray();

        return $days;
    }

    /**
     * Re-sync the Shopify metafields for products touched by a quick-set delete.
     * Only the matching location/date entries are removed from custom.json, while
     * other locations and other dates stay exactly as they are.
     */
    protected function syncImmediateInventoryRemovalForToday(array $locationNames, string $todayDate, array $affectedProductIds): void
    {
        if (empty($affectedProductIds)) {
            return;
        }

        $api = $this->getShopApi();
        $existingMetafields = $this->fetchExistingMetafields($api, $affectedProductIds, 'json');
        $metafieldMutations = [];

        foreach ($affectedProductIds as $productId) {
            $currentMetafield = $existingMetafields[$productId] ?? null;
            if (!$currentMetafield) {
                continue;
            }

            $existingData = json_decode($currentMetafield['value'] ?? '[]', true);
            if (!is_array($existingData)) {
                $existingData = [];
            }

            $updatedData = $this->removeImmediateInventoryEntriesForToday(
                $existingData,
                $locationNames,
                $todayDate
            );

            if ($updatedData === $existingData) {
                continue;
            }

            $metafieldMutations[] = [
                'ownerId' => "gid://shopify/Product/{$productId}",
                'namespace' => 'custom',
                'key' => 'json',
                'value' => json_encode($updatedData),
                'type' => 'json',
            ];
        }

        // Only products Shopify returned above. A product that was deleted in Shopify can still be in our weekday
        // schedule, and sending it would make Shopify refuse the whole call, including the other products' deletes.
        $availableOnMutations = [];
        foreach (array_keys($existingMetafields) as $productId) {
            $availableOnMutations[] = [
                'productId' => $productId,
                'availableDays' => json_encode($this->fetchAvailableDays($productId)),
            ];
        }

        $metafieldMutations = array_merge(
            $metafieldMutations,
            $this->buildUpdateAvailableOnMetafields($api, $availableOnMutations)
        );

        foreach (array_chunk($metafieldMutations, 25) as $chunk) {
            if (!empty($chunk)) {
                $this->batchUpdateMetafields($api, $chunk);
            }
        }
    }

    /**
     * Remove only the exact location/date entries that belong to the quick-set
     * delete action. Everything else is preserved so other weekdays remain safe.
     */
    protected function removeImmediateInventoryEntriesForToday(array $existingData, array $locationNames, string $todayDate): array
    {
        return array_values(array_filter($existingData, function ($entry) use ($locationNames, $todayDate) {
            if (!is_string($entry)) {
                return true;
            }

            $parts = explode(':', $entry);
            if (count($parts) !== 3) {
                return true;
            }

            [$entryLocation, $entryDate] = $parts;

            return !(in_array($entryLocation, $locationNames, true) && $entryDate === $todayDate);
        }));
    }

    /**
     * The quick-set screen uses the same location scope the operations pages use:
     * active operational locations only, without the helper/system locations.
     */
    protected function getQuickSetLocationsQuery()
    {
        return Locations::query()
            ->where('is_active', 'Y')
            ->whereNotIn('name', ['Default Menu', 'Additional Inventory', 'Delivery'])
            ->orderBy('name', 'asc');
    }

    /**
     * One row per location holding both days: the normal keys are today's stock, the
     * "yesterday_" keys are the leftovers the storefront still sells as yesterday's items.
     * "id" and "excluded" belong to the location's Exclude switch (excluded = true: Delete All skips it).
     */
    protected function buildQuickSetRowsWithYesterday($locations, array $todayContext): array
    {
        $todayRows = $this->buildQuickSetRows($locations, $todayContext['day'], $todayContext['date']);

        // null = products of every weekday, see buildQuickSetRows() for the reason.
        $yesterdayRows = collect($this->buildQuickSetRows($locations, null, $this->getYesterdayDate($todayContext)))
            ->keyBy('location');

        $locationIds = $locations->pluck('id', 'name');
        $excludedLocationIds = PersonalNotepad::getQuickSetExcludedLocationIds();

        return array_map(fn ($row) => $row + [
            'yesterday_total_quantity' => $yesterdayRows[$row['location']]['total_quantity'],
            'yesterday_products' => $yesterdayRows[$row['location']]['products'],
            'id' => $locationIds[$row['location']],
            'excluded' => in_array($locationIds[$row['location']], $excludedLocationIds, true),
        ], $todayRows);
    }

    /**
     * Build one row per location so the view always shows the full operational list,
     * even when a location currently has zero immediate inventory for the given date.
     *
     * $day limits the lookup to products scheduled on that weekday. Pass null to check the
     * products of every weekday: yesterday's leftovers stay on sale even if the product was
     * taken off yesterday's weekday in the schedule this morning, so they must still show up.
     */
    protected function buildQuickSetRows($locations, ?string $day, ?string $todayDate = null): array
    {
        $locationNames = collect($locations)->pluck('name')->values()->all();

        if (empty($locationNames)) {
            return [];
        }

        $todayDate = $todayDate ?? $this->getTodayContext()['date'];

        // The database rows are the reusable weekday schedule. Quick Set must
        // read the live dated Shopify entries for today so a one-day holiday
        // delete does not look like a permanent schedule change.
        $scheduledProductIds = LocationProductsTable::query()
            ->whereIn('location', $locationNames)
            ->where('inventory_type', 'immediate')
            ->when($day !== null, fn ($query) => $query->where('day', $day))
            ->pluck('product_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $liveInventoryRows = collect();

        if (!empty($scheduledProductIds)) {
            $existingMetafields = $this->fetchExistingMetafields($this->getShopApi(), $scheduledProductIds, 'json');

            foreach ($scheduledProductIds as $productId) {
                $currentMetafield = $existingMetafields[$productId] ?? null;
                $existingData = json_decode($currentMetafield['value'] ?? '[]', true);

                if (!is_array($existingData)) {
                    continue;
                }

                foreach ($existingData as $entry) {
                    if (!is_string($entry)) {
                        continue;
                    }

                    $parts = explode(':', $entry);
                    if (count($parts) !== 3) {
                        continue;
                    }

                    [$entryLocation, $entryDate, $entryQuantity] = $parts;
                    if (!in_array($entryLocation, $locationNames, true) || $entryDate !== $todayDate) {
                        continue;
                    }

                    $liveInventoryRows->push((object) [
                        'location' => $entryLocation,
                        'product_id' => (int) $productId,
                        'total_quantity' => (int) $entryQuantity,
                    ]);
                }
            }
        }

        $groupedInventory = $liveInventoryRows
            ->groupBy(function ($inventoryRow) {
                return $inventoryRow->location . '|' . $inventoryRow->product_id;
            })
            ->map(function ($inventoryRows) {
                $firstRow = $inventoryRows->first();

                return (object) [
                    'location' => $firstRow->location,
                    'product_id' => $firstRow->product_id,
                    'total_quantity' => $inventoryRows->sum('total_quantity'),
                ];
            })
            ->values();

        $productIdsForTitles = $groupedInventory->pluck('product_id')->filter()->unique()->values()->all();

        $productTitles = empty($productIdsForTitles)
            ? collect()
            : Products::query()
                ->whereIn('product_id', $productIdsForTitles)
                ->pluck('title', 'product_id');

        $inventoryByLocation = $groupedInventory->groupBy('location');

        return collect($locationNames)->map(function ($locationName) use ($inventoryByLocation, $productTitles) {
            $products = collect($inventoryByLocation->get($locationName, []))
                ->map(function ($inventoryRow) use ($productTitles) {
                    $productId = (int) $inventoryRow->product_id;
                    $productTitle = trim((string) ($productTitles[$productId] ?? ''));

                    return [
                        'product_id' => $productId,
                        'title' => $productTitle !== '' ? $productTitle : "Product #{$productId}",
                        'quantity' => (int) $inventoryRow->total_quantity,
                    ];
                })
                ->sortBy('title', SORT_NATURAL | SORT_FLAG_CASE)
                ->values();

            return [
                'location' => $locationName,
                'total_quantity' => (int) $products->sum('quantity'),
                'products' => $products->all(),
            ];
        })->all();
    }

    /**
     * Use the same Shopify API lookup path for quick-set reads and writes.
     */
    protected function getShopApi()
    {
        $shop = Auth::user();
        if (!isset($shop) || !$shop) {
            $shop = User::find(env('db_shop_id', 1));
        }

        return $shop->api();
    }

    /**
     * Keep the business date aligned with the rest of the immediate inventory
     * logic, which already uses Europe/Berlin rather than the server timezone.
     */
    protected function getTodayContext(): array
    {
        $nowBerlin = Carbon::now('Europe/Berlin');

        return [
            'date' => $nowBerlin->format('d-m-Y'),
            'day' => $nowBerlin->format('l'),
        ];
    }

    /**
     * Yesterday's date (dd-mm-YYYY), counted back from the same Berlin "today" the page uses.
     */
    protected function getYesterdayDate(array $todayContext): string
    {
        return Carbon::createFromFormat('d-m-Y', $todayContext['date'], 'Europe/Berlin')
            ->subDay()
            ->format('d-m-Y');
    }

    /**
     * Display the specified resource.
     */
    public function show(LocationProductsTable $locationProductsTable)
    {
        return $locationProductsTable;
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(LocationProductsTable $locationProductsTable)
    {
        return $locationProductsTable;
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, LocationProductsTable $locationProductsTable)
    {
        // Update logic here if needed
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(LocationProductsTable $locationProductsTable)
    {
        // Delete logic here if needed
    }

    /**
     * Get location products as JSON for all inventory types or a specific type.
     * Supports fetching immediate, preorder, and snacks_and_drinks inventory data.
     */
    public function getLocationsProductsJSON(Request $request)
    {
        $location = $request->input('strFilterLocation');
        $inventoryType = $request->input('inventory_type', 'immediate');

        if ($inventoryType == 'both' || $inventoryType == 'all') {
            // Fetch data for all three inventory types
            $immediateProducts = LocationProductsTable::join('products', 'products.product_id', '=', 'location_products_tables.product_id')
                ->where('products.status', 'active')
                ->where('location_products_tables.location', $location)
                ->where('inventory_type', 'immediate')
                ->get();

            $preorderProducts = LocationProductsTable::join('products', 'products.product_id', '=', 'location_products_tables.product_id')
                ->where('products.status', 'active')
                ->where('location_products_tables.location', $location)
                ->where('inventory_type', 'preorder')
                ->get();

            $snacksAndDrinksProducts = LocationProductsTable::join('products', 'products.product_id', '=', 'location_products_tables.product_id')
                ->where('products.status', 'active')
                ->where('location_products_tables.location', $location)
                ->where('inventory_type', 'snacks_and_drinks')
                ->get();

            return response()->json([
                'data' => [
                    'immediate' => $immediateProducts,
                    'preorder' => $preorderProducts,
                    'snacks_and_drinks' => $snacksAndDrinksProducts,
                ]
            ]);
        } else {
            // Fetch data for the specified inventory type
            $products = LocationProductsTable::join('products', 'products.product_id', '=', 'location_products_tables.product_id')
                ->where('products.status', 'active')
                ->where('location_products_tables.location', $location)
                ->where('inventory_type', $inventoryType)
                ->get();

            return response()->json([
                'data' => [
                    $inventoryType => $products
                ]
            ]);
        }
    }

    public function ImportDefaultMenu(Request $request){
        $location = $request->input('strFilterLocation');
        $inventoryType = $request->input('inventory_type', 'immediate');

        $arrDefaultProducts = LocationProductsTable::where('location', 'Default Menu')
                                                    ->where('inventory_type', $inventoryType)
                                                    ->get();

        $productsToInsert = [];

        foreach ($arrDefaultProducts as $product) {
            // Copy the 'Default Menu' location and set it to the new location
            $newProduct = $product->toArray();  // Convert the product to an array

            // Unset the 'id' field to ensure Laravel does not attempt to insert it
            if(empty($newProduct['day']))
                continue;
            unset($newProduct['id']);
            unset($newProduct['created_at']);
            unset($newProduct['updated_at']);

            // Set the new location
            $newProduct['location'] = $location;

            // Collect the modified product
            $productsToInsert[] = $newProduct;
        }

        // Bulk insert products for the new location
        LocationProductsTable::where('location', $location)
                            ->where('inventory_type', $inventoryType)
                            ->delete();
        if (!empty($productsToInsert)) {
            LocationProductsTable::insert($productsToInsert);
        }

        return response()->json([
            'data' => [
                $inventoryType => $productsToInsert
            ]
        ]);
    }
}
