<?php

namespace App\Http\Controllers;

use App\Models\LocationRevenue;
use App\Models\Locations;
use App\Models\Orders;
use App\Models\Metafields;
use App\Models\PersonalNotepad;
use App\Models\StoreLocations;
use App\Models\Stores;
use Illuminate\Http\Request;
use Carbon\Carbon;

class LocationRevenueController extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        $yearsMonths = [];
        $currentYear = (int)date('Y');
        $currentMonth = (int)date('m');

        // Define the range of years you want to generate the array for
        $startYear = $currentYear - 1; // 1 year back
        // $endYear = $currentYear + 1;   // 1 year ahead
        $endYear = $currentYear;

        for ($year = $startYear; $year <= $endYear; $year++) {
            for ($month = 1; $month <= $currentMonth; $month++) {
                $date = sprintf('%04d-%02d-01', $year, $month);
                $formattedDisplay = date('m-y', strtotime($date));
                $formattedQuery = date('Y-m', strtotime($date));
                $yearsMonths[$formattedQuery] = $formattedDisplay;
            }
        }

        $arrLocations = Locations::whereNot('name', 'Additional Inventory')->orderBy('name', 'asc')->get();
        $personal_notepad = PersonalNotepad::select('note')->where('key', 'LOCATION_REVENUE')->first();
        $arrStores = Stores::where('is_active', 'Y')->orderBy('name', 'asc')->get();
        foreach ($arrStores as $arrStore) {
            $count_locations = StoreLocations::where('store_id', $arrStore->id)->count();
            $arrStore->count_locations = $count_locations;
        }
        // $html = $this->getLocationsRevenueList(request());

        return view('locations_revenue', ['years_months' => $yearsMonths, 'arrLocations' => $arrLocations, 'personal_notepad' => optional($personal_notepad)->note, 'arrStores' => $arrStores]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        return 'Done';
    }

    /**
     * Display the specified resource.
     */
    public function show(LocationRevenue $locationRevenue)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(LocationRevenue $locationRevenue)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, LocationRevenue $locationRevenue)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(LocationRevenue $locationRevenue)
    {
        //
    }

    public function getLocationsRevenueList(Request $request)
    {

        $nTotalItemsSold = 0;
        $nTotalItemsCreated = 0;
        $nTotalAmount = 0;
        $no_status = 0;
        $cancelled = 0;
        $refunded = 0;
        $nTotalPreorders = 0;
        $nTotalImmediateInventory = 0;
        $nTotalImmediateInventoryItemsSold = 0;
        $arr_no_status = [];
        $arr_cancelled = [];
        $arr_refunded = [];
        $arr_preorders = [];
        $arr_immediate_inventory = [];
        $arr_immediate_inventory_items_sold = [];

        // $locations_revenue = LocationRevenue::where('location', $request->input('strFilterLocation'))
        //                                     ->where('date', $request->input('strFilterDate'))
        //                                     ->get()->toArray();

        // $arrOrders = Orders::selectRaw('location, DATE_FORMAT(date, "%Y-%m") as month_year, SUM(total_price) as total_revenue')
        //                                     ->whereRaw("location in (select name from locations)
        //                                                 and financial_status = 'paid'")
        //                                     ->groupBy('location', 'month_year')
        //                                     ->get()->toArray();

        if (empty($request->input('strFilterFromDate')) || empty($request->input('strFilterToDate')) || (empty($request->input('strFilterLocation')) && empty($request->input('strFilterStore')))) {
            return response()->json('No data found', 404);
        }

        $startDate = Carbon::createFromFormat('d.m.Y', $request->input('strFilterFromDate'), 'Europe/Berlin')->format('Y-m-d');
        $endDate = Carbon::createFromFormat('d.m.Y', $request->input('strFilterToDate'), 'Europe/Berlin')->format('Y-m-d');
        $startDatePresentable = Carbon::createFromFormat('d.m.Y', $request->input('strFilterFromDate'), 'Europe/Berlin')->format('j M Y');
        $endDatePresentable = Carbon::createFromFormat('d.m.Y', $request->input('strFilterToDate'), 'Europe/Berlin')->format('j M Y');

        $dates = [];
        $currentDate = Carbon::createFromFormat('Y-m-d', $startDate, 'Europe/Berlin');
        $endDateCarbon = Carbon::createFromFormat('Y-m-d', $endDate, 'Europe/Berlin');

        while ($currentDate->lte($endDateCarbon)) {
            $dates[$currentDate->format('Y-m-d')] = $currentDate->format('Y-m-d');
            $currentDate->addDay();
        }

        $strFilterLocation = $request->input('strFilterLocation');
        $strFilterStore = $request->input('strFilterStore');
        $arrStore = Stores::where('name', $strFilterStore)->first();
        $html = "";
        $arrLocations = [];
        $batchedImmediateInventory = [];

        if (!empty($strFilterStore)) {
            // Use left outer join to get locations associated with this store
            // This ensures we get all store locations with their corresponding location details
            if (!empty($arrStore) && $arrStore->uuid == "ADMIN") {
                $arrLocations = Locations::where('is_active', 'Y')->whereNotIn('name', ['Additional Inventory', 'Default Menu', 'Delivery'])->orderBy('name', 'ASC')->get();
            } else {
                $arrLocations = StoreLocations::leftJoin('locations', 'locations.name', '=', 'store_locations.location')
                    ->where('store_locations.store_id', $arrStore->id)
                    ->select('locations.*')
                    ->where('locations.is_active', 'Y')
                    ->whereNotIn('locations.name', ['Additional Inventory', 'Default Menu', 'Delivery'])
                    ->orderBy('locations.name', 'ASC')
                    ->get();
            }
        } else {
            $arrLocations = Locations::where('name', $strFilterLocation)->where('is_active', 'Y')->whereNotIn('name', ['Additional Inventory', 'Default Menu', 'Delivery'])->orderBy('name', 'ASC')->get();
        }

        // $arrLocation = Locations::where('name', $strFilterLocation)->first();

        foreach ($arrLocations as $arrLocation) {
            // Reset counters for each location
            $nTotalItemsSold = 0;
            $nTotalItemsCreated = 0;
            $nTotalAmount = 0;
            $no_status = 0;
            $cancelled = 0;
            $refunded = 0;
            $nTotalPreorders = 0;
            $nTotalImmediateInventory = 0;
            $nTotalImmediateInventoryItemsSold = 0;
            // Part of the immediate inventory items sold above that were yesterday's
            // leftovers (line property yesterday_item = Y). Today's fresh items sold =
            // Items Sold Immediate Inventory - this number.
            $nTotalImmediateInventoryYesterdayItemsSold = 0;
            $arr_no_status = [];
            $arr_cancelled = [];
            $arr_refunded = [];
            $arr_preorders = [];
            $arr_immediate_inventory = [];
            $arr_immediate_inventory_items_sold = [];

            // Batch fetch all immediate inventory data to avoid N+1 queries
            // Using shared method from ShopifyController and formatting for orders view
            $batchedImmediateInventory = ShopifyController::getBatchImmediateInventory([$arrLocation], $dates, true);

            foreach ($dates as $date) {
                $arrImmediateInventory = $batchedImmediateInventory[$date][$arrLocation->name];
                foreach ($arrImmediateInventory as $product_name => $quantity) {
                    if ($date <= Carbon::now('Europe/Berlin')->format('Y-m-d')) {
                        // $nTotalItemsCreated += $quantity;
                        $nTotalImmediateInventory += $quantity;
                    }
                }
            }

            // Fetch all orders and related metafields in one go
            $query = Orders::whereBetween('date', [$startDate, $endDate]);
            $query->where('location', $arrLocation->name);
            $orders = $query->orderBy('date', 'asc')->get();

            $orderIds = $orders->pluck('order_id');
            $metafields = Metafields::whereIn('order_id', $orderIds)->get()->groupBy('order_id');
            $nTotalOrders = 0;

            if($request->input('chkFilterSnacksAndDrinks') != 'Y') {
                $nTotalOrders = count($orders);
            }

            foreach ($orders as $order) {
                $arrLineItems = json_decode($order->line_items, true);
                $orderMetafields = $metafields->get($order->order_id, collect());

                // When "Snacks and Drinks" filter is active, skip ALL orders that don't contain snacks/drinks items
                // This ensures only snacks/drinks orders are included in ALL calculations (revenue, status, items, etc.)
                if ($request->input('chkFilterSnacksAndDrinks') == 'Y') {
                    // Flag to track if at least one line item is a snack/drink
                    $hasSnacksAndDrinks = false;

                    if (isset($arrLineItems)) {
                        foreach ($arrLineItems as $key => $arrLineItem) {
                            if ($this->lineItemPropertyValue($arrLineItem, 'snacks_and_drinks') === 'Y') {
                                $hasSnacksAndDrinks = true;
                                break; // Found at least one snack/drink item, no need to check further
                            }
                        }
                    }

                    // Skip this order entirely if it doesn't contain any snacks/drinks items
                    // This order will not be counted in revenue, status counts, items sold, or any other metrics
                    if (!$hasSnacksAndDrinks) {
                        continue;
                    }

                    // Count this order exactly once (regardless of how many snack/drink items it has)
                    $nTotalOrders++;
                }

                $arrFields = [];
                foreach ($orderMetafields as $metafield) {
                    $arrFields[] = $metafield->key;

                    if ($metafield->key == 'status') {
                        $statusValue = json_decode($metafield->value, true);
                        if (! empty($statusValue)) {
                        } else {
                            $arr_no_status[$order->order_id] = $order->number;
                            $no_status++;
                        }
                    }
                }

                if (! in_array('status', $arrFields)) {
                    $arr_no_status[$order->order_id] = $order->number;
                    $no_status++;
                }
                if (strtolower((string) $order->financial_status) == 'refunded') {
                    $arr_refunded[$order->order_id] = $order->number;
                    $refunded++;
                }

                if (strtolower($order->financial_status) == 'paid') {
                    $nTotalAmount += $order->total_price;
                }

                //items sold
                if (empty($order->cancel_reason) && empty($order->cancelled_at)) {
                    if (isset($arrLineItems)) {
                        foreach ($arrLineItems as $key => $arrLineItem) {
                            // $nTotalItemsSold += (int) $arrLineItem['quantity'];
                            if (! empty($arrLineItem['properties'])) {
                                // Deposits are charges, not food quantities. The parent order
                                // already contributes to revenue and status totals above,
                                // so skip only this item when either deposit flag is enabled.
                                if ($this->lineItemPropertyValue($arrLineItem, '_pfand') === 'Y'
                                    || $this->lineItemPropertyValue($arrLineItem, '_pfand_auto') === 'Y') {
                                    continue;
                                }

                                if ($this->lineItemPropertyValue($arrLineItem, 'immediate_inventory') === 'Y') {
                                    $nTotalImmediateInventoryItemsSold += (int) $arrLineItem['quantity'];
                                    $arr_immediate_inventory_items_sold[$order->order_id] = $order->number;

                                    // Same rule as OrdersController: yesterday_item = Y means the
                                    // customer bought one of yesterday's leftover items, so it is
                                    // also counted in the "Yesterday" column (a part of the total above).
                                    if ($this->lineItemPropertyValue($arrLineItem, 'yesterday_item') === 'Y') {
                                        $nTotalImmediateInventoryYesterdayItemsSold += (int) $arrLineItem['quantity'];
                                    }
                                }
                                else {
                                    // Keep the existing preorder fallback for nondeposit items
                                    // whose properties do not carry an immediate inventory flag.
                                    $nTotalPreorders += (int) $arrLineItem['quantity'];
                                    $arr_preorders[$order->order_id] = $order->number;
                                }
                            } 
                        }
                    }
                } else {
                    $arr_cancelled[$order->order_id] = $order->number;
                    $cancelled++;
                }

                // //items created
                // if (isset($arrLineItems)) {
                //     foreach ($arrLineItems as $key => $arrLineItem) {
                //         //items created - counting preorder items
                //         if (! empty($arrLineItem['properties'])) {
                //             if ($arrLineItem['properties'][6]['name'] == 'immediate_inventory' && $arrLineItem['properties'][6]['value'] == 'Y') {
                //                 //skip if immediate inventory because it's being counted separately below
                //                 continue;
                //             }
                //         }

                //         // $nTotalItemsCreated += $arrLineItem['quantity'];
                //         $nTotalPreorders += $arrLineItem['quantity'];
                //     }
                // }
            }




            // Sort all order arrays by order number (value) for sequential display in detail rows
            asort($arr_no_status, SORT_NUMERIC);
            asort($arr_cancelled, SORT_NUMERIC);
            asort($arr_refunded, SORT_NUMERIC);
            asort($arr_preorders, SORT_NUMERIC);
            asort($arr_immediate_inventory_items_sold, SORT_NUMERIC);

            // Main data row only - no detail rows sent to DataTables
            $html .= "<tr>";
            $html .= "<td class='location-data'>" . $arrLocation->name . "</td>";
            $html .= "<td class='date-data text-center'>" . $startDatePresentable . " - " . $endDatePresentable . "</td>";
            $html .= "<td class='store-data'>" . $strFilterStore . "</td>";
            $html .= "<td class='revenue-data text-end'>&euro; " . number_format($nTotalAmount, 2, ",", ".") . "</td>";
            $html .= "<td class='no-status-data text-end'>" . $no_status . "</td>";
            $html .= "<td class='cancelled-data text-end'>" . $cancelled . "</td>";
            $html .= "<td class='refunded-data text-end'>" . $refunded . "</td>";
            // $html .= "<td class='items-sold-data text-end'>" . $nTotalItemsSold . "</td>";
            // $html .= "<td class='items-created-data text-end' data-location='" . $arrLocation->name . "' data-start-date='" . $startDatePresentable . "' data-end-date='" . $endDatePresentable . "' data-store='" . $strFilterStore . "' data-total-orders='" . count($orders) . "' data-no-status-orders='" . addslashes(implode(', ', $arr_no_status)) . "' data-cancelled-orders='" . addslashes(implode(', ', $arr_cancelled)) . "' data-refunded-orders='" . addslashes(implode(', ', $arr_refunded)) . "'>" . $nTotalItemsCreated . "</td>";
            $html .= "<td class='preorders-data text-end' data-preorders='" . addslashes(implode(', ', $arr_preorders)) . "'>" . $nTotalPreorders . "</td>";
            $html .= "<td class='immediate-inventory-data text-end'>" . $nTotalImmediateInventory . "</td>";
            // This cell holds all data attributes needed for detail rows display
            $html .= "<td class='immediate-inventory-items-sold-data text-end' data-location='" . $arrLocation->name . "' data-start-date='" . $startDatePresentable . "' data-end-date='" . $endDatePresentable . "' data-store='" . $strFilterStore . "' data-total-orders='" . $nTotalOrders . "' data-no-status-orders='" . addslashes(implode(', ', $arr_no_status)) . "' data-cancelled-orders='" . addslashes(implode(', ', $arr_cancelled)) . "' data-refunded-orders='" . addslashes(implode(', ', $arr_refunded)) . "' data-preorders='" . addslashes(implode(', ', $arr_preorders)) . "' data-immediate-inventory='" . $nTotalImmediateInventory . "' data-immediate-inventory-items-sold='" . addslashes(implode(', ', $arr_immediate_inventory_items_sold)) . "'>" . $nTotalImmediateInventoryItemsSold . "</td>";
            // Last column: how many of the immediate inventory items sold were yesterday's leftovers
            $html .= "<td class='immediate-inventory-yesterday-items-sold-data text-end'>" . $nTotalImmediateInventoryYesterdayItemsSold . "</td>";
            $html .= "</tr>";
            // }
        }


        // $html .= "<tr>";

        // foreach ($locations_revenue as $key => $location_revenue) {
        //     $html .= '<td style="width: 25%;">';
        //     $html .= "<select name='nQuantity[" . $location_revenue['product_id'] . "]' class='form-select nQuantity'>";
        //     for($i = 1; $i <= 8; $i++) {
        //         if($i == $location_revenue['quantity'])
        //             $bQty = "selected";
        //         else
        //             $bQty = "";
        //         $html .= '<option value="'. $i . '" ' . $bQty . '>'. $i . '</option>';
        //     }
        //     $html .= "</select>";
        //     $html .= '</td>';
        // }

        // $html .= "</tr>";

        // $html .= "</tbody>";
        // $html .= "</table>";
        // echo $html;
        // dd();
        return $html;
    }

    /**
     * Read a Shopify item property by name instead of assuming a fixed position.
     * Deposit items can have only two properties, and checkout extensions can
     * reorder food-item properties. Missing flags return the supplied default.
     */
    private function lineItemPropertyValue(array $lineItem, string $propertyName, $default = null)
    {
        if (empty($lineItem['properties']) || ! is_array($lineItem['properties'])) {
            return $default;
        }

        foreach ($lineItem['properties'] as $property) {
            if (($property['name'] ?? null) === $propertyName) {
                return $property['value'] ?? $default;
            }
        }

        return $default;
    }
}
