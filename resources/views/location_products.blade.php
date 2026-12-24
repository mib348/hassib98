@extends('shopify-app::layouts.default')

@section('styles')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/fontawesome.min.css" integrity="sha512-B46MVOJpI6RBsdcU307elYeStF2JKT87SsHZfRSkjVi4/iZ3912zXi45X5/CBr/GbCyLx6M1GQtTKYRd52Jxgw==" crossorigin="anonymous" referrerpolicy="no-referrer" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/css/solid.min.css" integrity="sha512-/r+0SvLvMMSIf41xiuy19aNkXxI+3zb/BN8K9lnDDWI09VM0dwgTMzK7Qi5vv5macJ3VH4XZXr60ip7v13QnmQ==" crossorigin="anonymous" referrerpolicy="no-referrer" />
<style>
    .save-day{display:none !important; float:right !important;}
    .loading-icon {
        display: none;
        margin-left: 5px; /* Add some spacing */
    }
    .loading-icon.show {
        display: inline-block !important;
    }
    /* The bin icons are plain icons, not buttons, so the locked fieldset does not stop clicks on them by itself */
    #location_products_lists:disabled .remove-product-btn {
        pointer-events: none;
        opacity: 0.5;
    }
    
    /* Base Column Styles */
    .day-column {
        width: 146px;
        min-width: 146px;
    }
    .product-cell {
        min-width: 200px;
    }
    .quantity-cell {
        min-width: 80px;
    }

    /* Quantity dropdown ("8" / "999"), on ALL screen sizes (laptop and phone).
       Bootstrap's dropdown keeps a wide empty space on the right (36px) for its arrow icon, and on phones
       the mobile rule below shrinks every dropdown's padding to 4px. In this narrow column either way
       the number gets cut ("999" shows as "9" on laptop) or the arrow sits on top of it (phone).
       So the quantity dropdown gets its own slim paddings: 8px left for the number, 22px right just for
       the arrow (drawn 6px from the edge). "Two classes" (.form-select.nQuantity) beats the plain
       ".form-select" mobile rule, so these values win on phones too. */
    .form-select.nQuantity {
        min-width: 64px;
        padding-left: 8px;
        padding-right: 22px;
        background-position: right 6px center;
    }

    .remove-product-btn{cursor:pointer;}

    /* Preorder Table Specifics */
    .preorder_table .table-responsive {
        overflow-x: auto;
        position: relative; /* Ensure that sticky elements are positioned correctly */
    }

    .preorder_table .table-wrapper {
        position: relative; /* Create a positioning context for sticky elements */
    }

    .preorder_table table {
        width: auto; /* Allow the table to expand horizontally */
        table-layout: fixed; /* Use fixed table layout algorithm */
    }

    .preorder_table thead th, tbody td {
        border: 1px solid #dee2e6;
    }

    .preorder_table thead th {
        background-color: #f9f9f9;
        position: sticky;
        top: 0;
        z-index: 10;
        box-shadow: 0 1px 1px rgba(0,0,0,0.05);
    }

    .preorder_table .fixed-column {
        position: sticky;
        left: 0;
        background-color: #fff;
        z-index: 5;
        box-shadow: 1px 0 1px rgba(0,0,0,0.05);
    }
    
    /* Corner cell (Top Left) needs highest Z-Index */
    .preorder_table thead th.fixed-column {
        z-index: 20;
    }

    .preorder_table .fixed-column.day-column {
        min-width: 150px;
        max-width: 150px;
        width: 150px;
    }

    .preorder_table .product-cell {
        min-width: 221px;
        max-width: 250px;
        width: 221px;
        white-space: nowrap; /* Prevent text wrapping */
    }
    .preorder_table .quantity-cell {
        min-width: 94px;
        max-width: 100px;
        width: 94px;
        white-space: nowrap; /* Prevent text wrapping */
    }

    .preorder_table .day-column {
        min-width: 150px;
        max-width: 150px;
        width: 150px;
    }

    .preorder_table .action-column {
        min-width: 50px;
        max-width: 50px;
        width: 50px;
    }

    /* Responsive Adjustments */
    @media (max-width: 768px) {
        .day-column, 
        .preorder_table .fixed-column.day-column,
        .preorder_table .day-column {
            width: 110px !important;
            min-width: 110px !important;
            max-width: 110px !important;
        }

        .product-cell,
        .preorder_table .product-cell {
            width: 160px !important;
            min-width: 160px !important;
        }

        /* Quantity column on phones: 100px (was 70px) so the quantity dropdown ("8" or "999")
           AND the red trash icon next to it both fit without squeezing the number out of sight. */
        .quantity-cell,
        .preorder_table .quantity-cell {
            width: 100px !important;
            min-width: 100px !important;
        }
        
        .save-day {
            padding: 2px 4px;
            font-size: 10px;
            margin-top: 2px;
            float: none !important;
            display: block;
            width: 100%;
        }

        .form-select, .form-control {
            font-size: 12px;
            padding: 4px;
        }

        /* Adjust Immediate Inventory Table */
        .table-responsive .table {
            min-width: 800px; /* Force scroll triggered on small screens */
        }
    }
</style>
@endsection

@section('content')
{{-- AppBridge v4 App Nav - Global Navigation Menu --}}
@include('partials.app_nav')

{{-- AppBridge v4 Title Bar using s-page web component --}}
<s-page heading="Location Products">
    @include('partials.app_page_actions', ['primaryAction' => ['label' => 'Location Order Overview', 'path' => '/orders']])
</s-page>

<div class="container-fluid p-2">
    <div class="admin-help-row">
        <span class="fw-semibold">Page help</span>
        @include('partials.admin_help_tooltip', ['text' => 'Manage preorder and immediate inventory quantities by location. Changes here control what each location can sell or prepare on each weekday block.'])
    </div>
    <div class="row">
        <div class="col-md-12">
            {{-- Keep the quick-set entry next to the location selector so both
                 location-specific editing and same-day bulk cleanup live in one place. --}}
            <div class="row g-3 mb-3 align-items-end">
                <div class="col-12 col-lg-6">
                    <div class="form-group mb-0">
                        <h5 for="strFilterLocation" class="admin-help-label">Location
                            @include('partials.admin_help_tooltip', ['text' => 'Choose the location whose inventory tables you want to edit. All visible quantity inputs below refresh for this selection.'])
                            {{-- Spins while LoadList() fetches the chosen location, so the admin sees why the tables are locked --}}
                            <div id="location_list_loading_icon" class="spinner-border spinner-border-sm text-danger loading-icon" role="status"></div>
                        </h5>
                        <select id="strFilterLocation" name="strFilterLocation" class="form-select">
                            <option value="" selected>--- Select Location ---</option>
                            @foreach($arrLocations as $location)
                            <option value="{{ $location->name }}">{{ $location->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="col-12 col-lg-6 d-flex justify-content-lg-end align-items-center gap-2">
                    <button
                        type="button"
                        class="btn btn-primary"
                        onclick="navigateToPage('/location_products/quick-set')"
                    >
                        Location Products Quick Set
                    </button>
                    @include('partials.admin_help_tooltip', ['text' => 'Open the same-day quick cleanup screen for immediate inventory. Use it when admins need to remove today-only inventory fast across locations.'])
                </div>
            </div>

            {{-- Everything that shows or saves a location's products sits in this fieldset. While it is "disabled" the
                 browser locks every button and dropdown inside. It starts locked, and LoadList() only unlocks it once
                 the chosen location's products are on screen: saving earlier would store empty rows, or the previous
                 location's products, and overwrite the real schedule. --}}
            <fieldset id="location_products_lists" disabled>
            <br>
            <!-- Preorders Table -->
            <div class="d-flex flex-wrap align-items-center mb-2" style="gap: 10px;">
                <h5 class="mb-0 admin-help-label">PreOrder Inventory
                    @include('partials.admin_help_tooltip', ['text' => 'Preorder inventory controls planned quantities by weekday. Save All writes all visible weekday changes, Import Default Menu repopulates the table from the default menu setup for the selected location, and Set Infinite Qty sets every product in the table to 999 (unlimited) without saving.'])
                </h5>
                <button type="button" class="btn btn-primary btn-sm save-all-days_btn" data-inventory-type="preorder">
                    Save All
                    <div class="spinner-border spinner-border-sm text-danger loading-icon" role="status" data-inventory-type="preorder"></div>
                </button>
                @include('partials.admin_help_tooltip', ['text' => 'Save every visible preorder weekday change for the selected location in one request.'])
                <button type="button" class="btn btn-info btn-sm import_default_menu_btn text-white" data-inventory-type="preorder">
                    Import Default Menu
                    <div class="spinner-border spinner-border-sm text-danger loading-icon" role="status" data-inventory-type="preorder"></div>
                </button>
                @include('partials.admin_help_tooltip', ['text' => 'Replace the selected location\'s preorder product rows with the current default menu setup.'])
                {{-- "Set Infinite Qty" = one-click way to make every preorder product in the table
                     unlimited. 999 is the "unlimited" quantity value (it is the extra option only
                     preorder quantity dropdowns have). The click handler below only fills 999 into
                     the dropdowns, saving is still done with Save All, so this button needs no spinner. --}}
                <button type="button" class="btn btn-warning btn-sm set_infinite_qty_btn" data-inventory-type="preorder">
                    Set Infinite Qty
                </button>
                @include('partials.admin_help_tooltip', ['text' => 'Set the quantity of every product in the preorder table to 999 (unlimited) on all weekdays. This only changes the dropdowns, press Save All to store it.'])
            </div>
            <form id="location_products_form_preorder" class="clearfix">
                <input type="hidden" name="inventory_type" value="preorder">
                <div class="table-responsive preorder_table">
                    <div class="table-wrapper">
                        <table class="table table-bordered table-striped table-hover table-vcenter table-condensed js-dataTable-full" data-inventory-type="preorder">
                            @include('partials.location_products_table', ['inventoryType' => 'preorder', 'arrProducts' => $arrProducts])
                        </table>
                    </div>
                </div>
            </form>
            <br>

            <!-- Immediate Orders Table -->
            <div class="d-flex flex-wrap align-items-center mb-2" style="gap: 10px;">
                <h5 class="mb-0 admin-help-label">Immediate Inventory
                    @include('partials.admin_help_tooltip', ['text' => 'Immediate inventory is the fast-changing stock used for short-notice sales. Save All stores edited quantities, and Import Default Menu restores the current default product list for this inventory type.'])
                </h5>
                <button type="button" class="btn btn-primary btn-sm save-all-days_btn" data-inventory-type="immediate">
                    Save All
                    <div class="spinner-border spinner-border-sm text-danger loading-icon" role="status" data-inventory-type="immediate"></div>
                </button>
                @include('partials.admin_help_tooltip', ['text' => 'Save every visible immediate-inventory weekday change for the selected location in one request.'])
                <button type="button" class="btn btn-info btn-sm import_default_menu_btn text-white" data-inventory-type="immediate">
                    Import Default Menu
                    <div class="spinner-border spinner-border-sm text-danger loading-icon" role="status" data-inventory-type="immediate"></div>
                </button>
                @include('partials.admin_help_tooltip', ['text' => 'Replace the selected location\'s immediate-inventory product rows with the current default menu setup.'])
            </div>
            <form id="location_products_form_immediate">
                <input type="hidden" name="inventory_type" value="immediate">
                <div class="table-responsive">
                    <table class="table table-bordered table-striped table-hover table-vcenter table-condensed js-dataTable-full" data-inventory-type="immediate">
                        @include('partials.location_products_table', ['inventoryType' => 'immediate', 'arrProducts' => $arrProducts])
                    </table>
                </div>
            </form>

            {{-- <br>
            <!-- Snacks and Drinks Inventory Table -->
            <!-- This section manages inventory for snacks and drinks products which are tracked separately -->
            <!-- Data is stored in custom.snacks_and_drinks metafield in Shopify -->
            <h5 class="float-start">Snacks & Drinks Inventory</h5>
            <button type="button" class="float-start ms-3 btn btn-primary btn-sm save-all-days_btn float-right" data-inventory-type="snacks_and_drinks">
                Save All
                <div class="spinner-border spinner-border-sm text-danger loading-icon" role="status" data-inventory-type="snacks_and_drinks"></div>
            </button>
            <button type="button" class="float-start ms-3 btn btn-info btn-sm import_default_menu_btn float-right text-white" data-inventory-type="snacks_and_drinks">
                Import Default Menu
                <div class="spinner-border spinner-border-sm text-danger loading-icon" role="status" data-inventory-type="snacks_and_drinks"></div>
            </button>
            <br class="clearfix">
            <br class="clearfix">
            <form id="location_products_form_snacks_and_drinks">
                <input type="hidden" name="inventory_type" value="snacks_and_drinks">
                <div class="table-responsive preorder_table">
                    <div class="table-wrapper">
                        <table class="table table-bordered table-striped table-hover table-vcenter table-condensed js-dataTable-full" data-inventory-type="snacks_and_drinks">
                            @include('partials.location_products_table', ['inventoryType' => 'snacks_and_drinks', 'arrProducts' => $arrProducts])
                        </table>
                    </div>
                </div>
            </form> --}}
            </fieldset>

            <br>
            @php
                $variables = include resource_path('views/includes/notepad.php');
                extract($variables);
            @endphp

            <p>{!! nl2br(e($location_products_text)) !!}</p>
        </div>
    </div>
</div>
@endsection

@section('scripts')
    @parent
    @include('partials.app_navigation')

    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/js/fontawesome.min.js" integrity="sha512-NeFv3hB6XGV+0y96NVxoWIkhrs1eC3KXBJ9OJiTFktvbzJ/0Kk7Rmm9hJ2/c2wJjy6wG0a0lIgehHjCTDLRwWw==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.6.0/js/solid.min.js" integrity="sha512-L2znesU64H/rvdnaD4WBaRAmEcGvhBsVLXygPkhpgpUwcgjymD4amy68shdgZgLiIvyvV/vHRXAM4mTV8xqp+Q==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    {{-- SweetAlert2 (same CDN build used on the Quick Set and Locations pages) for the Set Infinite Qty "nothing to set" popup --}}
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>
    <script type="text/javascript">
        $(function(){
            const resolveAjaxErrorMessage = window.getAjaxErrorMessage || function(xhr, fallbackMessage) {
                const response = xhr && xhr.responseJSON ? xhr.responseJSON : null;

                if (response && response.message) {
                    return response.message;
                }

                if (response && response.error) {
                    return response.error;
                }

                if (xhr && xhr.statusText) {
                    return xhr.statusText;
                }

                return fallbackMessage;
            };

            $(document).on('change', '#strFilterLocation', function(e){
                LoadList(); // Load data for both inventory types
            });

            // Handle product addition
            $(document).on('click', '.add_product_btn', function () {
                let $currentButtonTd = $(this).closest('td');
                let $currentRow = $currentButtonTd.closest('tr');
                let $table = $currentRow.closest('table');
                let $theadRow = $table.find('thead tr#product-header');

                // Clone existing product and quantity cells
                let $lastProductTd = $currentRow.find('td.product-cell').last();
                let $lastQuantityTd = $currentRow.find('td.quantity-cell').last();

                let newProductTd = $lastProductTd.clone(true, true);
                let newQuantityTd = $lastQuantityTd.clone(true, true);

                // Reset the cloned select values
                newProductTd.find('select').val('');
                newQuantityTd.find('select.nQuantity').val(8);

                // Update the name attributes to include the new index
                let day = $currentRow.attr('class');
                newProductTd.find('select').attr('name', 'nProductId[' + day + '][]');
                newQuantityTd.find('select.nQuantity').attr('name', 'nQuantity[' + day + '][]');

                // Insert the cloned cells before the 'Add Product' button cell
                newProductTd.insertBefore($currentButtonTd);
                newQuantityTd.insertBefore($currentButtonTd);

                // Update headers
                updateHeaders($table);

                // Scroll the new column into view
                scrollToCell($table, newProductTd);
            });

            // Handle product removal
            $(document).on('click', '.remove-product-btn', function () {
                let $quantityTd = $(this).closest('td.quantity-cell');
                let $productTd = $quantityTd.prev('.product-cell');
                let $currentRow = $quantityTd.closest('tr');
                let $table = $currentRow.closest('table');

                // Remove the product and quantity cells
                $productTd.remove();
                $quantityTd.remove();

                // Update headers
                updateHeaders($table);

                // Scroll to the next visible cell or fixed column
                let $nextCell = $currentRow.find('.product-cell, .quantity-cell').first();
                if ($nextCell.length === 0) {
                    // If no product cells left, scroll to the fixed "Day" column
                    $nextCell = $currentRow.find('.fixed-column');
                }
                scrollToCell($table, $nextCell);
            });

            function scrollToCell($table, $cell) {
                let $tableWrapper = $table.closest('.table-responsive');
                let cellOffset = $cell.position().left;
                let wrapperScrollLeft = $tableWrapper.scrollLeft();
                let newScrollLeft = wrapperScrollLeft + cellOffset - $tableWrapper.position().left - 20; // Adjust as needed

                $tableWrapper.animate({
                    scrollLeft: newScrollLeft
                }, 500); // Adjust the duration as needed
            }


            // Helper function to update headers and keep everything in sync
            function updateHeaders($table) {
                let $theadRow = $table.find('thead tr#product-header');
                let $tbodyRows = $table.find('tbody tr');

                // Remove all product th elements (excluding fixed columns like 'Day' and 'Action')
                $theadRow.find('th').not('.fixed-column').remove();

                // Determine the maximum number of product columns across all rows
                let maxProductCellCount = 0;
                $tbodyRows.each(function() {
                    let cellCount = $(this).find('td.product-cell').length;
                    if (cellCount > maxProductCellCount) {
                        maxProductCellCount = cellCount;
                    }
                });

                // Insert product th elements after the 'Day' th and before 'Action' th (if present)
                let $dayTh = $theadRow.find('th.fixed-column').first();
                let $actionTh = $theadRow.find('th.fixed-column').last();
                let $referenceTh = $actionTh.length > 0 && $actionTh !== $dayTh ? $actionTh : null;

                for (let i = 1; i <= maxProductCellCount; i++) {
                    let $newTh = $('<th>', { colspan: 2, text: 'Product ' + i });
                    if ($referenceTh) {
                        $newTh.insertBefore($referenceTh);
                    } else {
                        $newTh.appendTo($theadRow);
                    }
                }
            }






            // Save button handler
            $(document).on('click', '.save-day', function() {
                const day = $(this).data('day');
                const location = $('#strFilterLocation').val();
                const inventoryType = $(this).closest('table').data('inventory-type');
                $(".remove-product-btn").prop('disabled', true);
                $(".remove-product-btn").attr('disabled', true);

                if (location === '') {
                    alert('Please Select Location');
                    return;
                }

                $(`.loading-icon[data-day="${day}"][data-inventory-type="${inventoryType}"]`).addClass('show');

                // Disable the save button while loading
                $(this).prop('disabled', true);

                const formData = {
                    _token: '{{ csrf_token() }}',
                    strFilterLocation: location,
                    day: [day],
                    inventory_type: inventoryType,
                    nProductId: {},
                    nQuantity: {}
                };

                // Get product IDs and quantities for the specific day
                $(`table[data-inventory-type="${inventoryType}"] tr.${day} .nProductId`).each(function(index) {
                    const productId = $(this).val();
                    formData.nProductId[day] = formData.nProductId[day] || [];
                    formData.nProductId[day].push(productId);
                });

                $(`table[data-inventory-type="${inventoryType}"] tr.${day} .nQuantity`).each(function(index) {
                    const quantity = $(this).val();
                    formData.nQuantity[day] = formData.nQuantity[day] || [];
                    formData.nQuantity[day].push(quantity);
                });

                $.ajax({
                    url: "{{ route('location_products.store') }}",
                    type: "POST",
                    data: formData,
                    dataType: "json",
                    success: function(data) {
                        // Success popup drawn with SweetAlert2 (Swal) instead of alert(): phone webviews inside
                        // Shopify often never show native alert() popups, while Swal is drawn inside the page itself,
                        // so the "saved" message now appears on mobile exactly like on the desktop web version.
                        Swal.fire({
                            icon: 'success',
                            title: 'Saved',
                            text: `${inventoryType.charAt(0).toUpperCase() + inventoryType.slice(1)} Data for ${day} Saved Successfully`,
                            confirmButtonText: 'Close'
                        });

                        // Hide the loading icon
                        $(`.loading-icon[data-day="${day}"][data-inventory-type="${inventoryType}"]`).removeClass('show');

                        // Re-enable the save button
                        $(`.save-day[data-day="${day}"][data-inventory-type="${inventoryType}"]`).prop('disabled', false);

                        $(".remove-product-btn").prop('disabled', false);
                        $(".remove-product-btn").attr('disabled', false);
                    },
                    error: function(error) {
                        const errorMessage = resolveAjaxErrorMessage(error, `Unable to save ${inventoryType} data for ${day}.`);
                        console.error(`Error saving ${inventoryType} Data for ${day}:`, errorMessage, error);
                        // Error popup via Swal too, so a failed save is also visible on phones (native alert() may be hidden there).
                        Swal.fire({
                            icon: 'error',
                            title: 'Unable to save',
                            text: `Error saving ${inventoryType} Data for ${day}: ` + errorMessage,
                            confirmButtonText: 'Close'
                        });

                        // Hide the loading icon on error as well
                        $(`.loading-icon[data-day="${day}"][data-inventory-type="${inventoryType}"]`).removeClass('show');

                        // Re-enable the save button on error
                        $(`.save-day[data-day="${day}"][data-inventory-type="${inventoryType}"]`).prop('disabled', false);

                        $(".remove-product-btn").prop('disabled', false);
                        $(".remove-product-btn").attr('disabled', false);
                    }
                });
            });

            // Save button handler
            $(document).on('click', '.save-all-days_btn', function() {
                const location = $('#strFilterLocation').val();
                const inventoryType = $(this).data('inventory-type');
                // Only the spinner inside THIS button is shown while it saves (not the ones of the buttons next to it).
                const $loadingIcon = $(this).find('.loading-icon');
                $(".remove-product-btn").prop('disabled', true);
                $(".remove-product-btn").attr('disabled', true);

                if (location === '') {
                    alert('Please Select Location');
                    return;
                }

                $loadingIcon.addClass('show');

                // Disable the save button while loading
                $(this).prop('disabled', true);
                $(`.save-day[data-inventory-type="${inventoryType}"]`).prop('disabled', true);

                const arrDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                const formData = {
                    _token: '{{ csrf_token() }}',
                    strFilterLocation: location,
                    "save-all-days": true,
                    inventory_type: inventoryType,
                    day: arrDays,
                    nProductId: {},
                    nQuantity: {}
                };

                // Get product IDs and quantities for the specific day
                arrDays.forEach(function(day) {
                    $(`table[data-inventory-type="${inventoryType}"] tr.${day} .nProductId`).each(function(index) {
                        const productId = $(this).val();
                        formData.nProductId[day] = formData.nProductId[day] || [];
                        formData.nProductId[day].push(productId);
                    });

                    $(`table[data-inventory-type="${inventoryType}"] tr.${day} .nQuantity`).each(function(index) {
                        const quantity = $(this).val();
                        formData.nQuantity[day] = formData.nQuantity[day] || [];
                        formData.nQuantity[day].push(quantity);
                    });
                });


                $.ajax({
                    url: "{{ route('location_products.store') }}",
                    type: "POST",
                    data: formData,
                    dataType: "json",
                    success: function(data) {
                        // Hide the loading icon
                        $loadingIcon.removeClass('show');

                        // Re-enable the save button
                        $(`.save-day[data-inventory-type="${inventoryType}"]`).prop('disabled', false);
                        $(`.save-all-days_btn[data-inventory-type="${inventoryType}"]`).prop('disabled', false);

                        $(".remove-product-btn").prop('disabled', false);
                        $(".remove-product-btn").attr('disabled', false);

                        // Show the message LAST, after the spinner and buttons are back to normal.
                        // SweetAlert2 (Swal) instead of alert(): phone webviews inside Shopify often never show
                        // native alert() popups, while Swal is drawn inside the page, so mobile users see it too.
                        Swal.fire({
                            icon: 'success',
                            title: 'Saved',
                            text: `${inventoryType.charAt(0).toUpperCase() + inventoryType.slice(1)} Data for all days Saved Successfully`,
                            confirmButtonText: 'Close'
                        });
                    },
                    error: function(error) {
                        const errorMessage = resolveAjaxErrorMessage(error, `Unable to save ${inventoryType} data for all days.`);
                        console.error(`Error saving ${inventoryType} Data for all days:`, errorMessage, error);

                        // Hide the loading icon on error as well
                        $loadingIcon.removeClass('show');

                        // Re-enable the save button on error
                        $(`.save-day[data-inventory-type="${inventoryType}"]`).prop('disabled', false);
                        $(`.save-all-days_btn[data-inventory-type="${inventoryType}"]`).prop('disabled', false);

                        $(".remove-product-btn").prop('disabled', false);
                        $(".remove-product-btn").attr('disabled', false);

                        // Show the message LAST, after the spinner is hidden. Swal popup so the error is visible on phones too.
                        Swal.fire({
                            icon: 'error',
                            title: 'Unable to save',
                            text: `Error saving ${inventoryType} Data for all days: ` + errorMessage,
                            confirmButtonText: 'Close'
                        });
                    }
                });
            });

            $(document).on('click', '.import_default_menu_btn', function() {
                const location = $('#strFilterLocation').val();
                const inventoryType = $(this).data('inventory-type');
                // Only the spinner inside THIS button is shown while it imports (not the ones of the buttons next to it).
                const $loadingIcon = $(this).find('.loading-icon');
                $(".remove-product-btn").prop('disabled', true);
                $(".remove-product-btn").attr('disabled', true);

                if (location === '') {
                    alert('Please Select Location');
                    return;
                }

                $loadingIcon.addClass('show');

                // Disable the save button while loading
                $(this).prop('disabled', true);
                $(`.save-day[data-inventory-type="${inventoryType}"]`).prop('disabled', true);

                const arrDays = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
                const formData = {
                    _token: '{{ csrf_token() }}',
                    strFilterLocation: location,
                    "import_default_menu": true,
                    inventory_type: inventoryType,
                    day: arrDays,
                    nProductId: {},
                    nQuantity: {}
                };

                // Get product IDs and quantities for the specific day
                arrDays.forEach(function(day) {
                    $(`table[data-inventory-type="${inventoryType}"] tr.${day} .nProductId`).each(function(index) {
                        const productId = $(this).val();
                        formData.nProductId[day] = formData.nProductId[day] || [];
                        formData.nProductId[day].push(productId);
                    });

                    $(`table[data-inventory-type="${inventoryType}"] tr.${day} .nQuantity`).each(function(index) {
                        const quantity = $(this).val();
                        formData.nQuantity[day] = formData.nQuantity[day] || [];
                        formData.nQuantity[day].push(quantity);
                    });
                });


                $.ajax({
                    url: "{{ route('ImportDefaultMenu') }}",
                    type: "POST",
                    data: formData,
                    dataType: "json",
                    success: function(data) {
                        LoadList();

                        // Hide the loading icon
                        $loadingIcon.removeClass('show');

                        // Re-enable the save button
                        $(`.save-day[data-inventory-type="${inventoryType}"]`).prop('disabled', false);
                        $(`.save-all-days_btn[data-inventory-type="${inventoryType}"]`).prop('disabled', false);

                        $(".remove-product-btn").prop('disabled', false);
                        $(".remove-product-btn").attr('disabled', false);
                        $(".import_default_menu_btn").attr('disabled', false);

                    },
                    error: function(error) {
                        const errorMessage = resolveAjaxErrorMessage(error, `Unable to import ${inventoryType} data for all days.`);
                        console.error(`Error importing ${inventoryType} Data for all days:`, errorMessage, error);

                        // Hide the loading icon on error as well
                        $loadingIcon.removeClass('show');

                        // Re-enable the save button on error
                        $(`.save-day[data-inventory-type="${inventoryType}"]`).prop('disabled', false);
                        $(`.save-all-days_btn[data-inventory-type="${inventoryType}"]`).prop('disabled', false);

                        $(".remove-product-btn").prop('disabled', false);
                        $(".remove-product-btn").attr('disabled', false);
                        $(".import_default_menu_btn").attr('disabled', false);

                        // Show the message LAST, after the spinner is hidden (alert() freezes the page until OK is clicked).
                        alert(`Error importing ${inventoryType} Data for all days: ` + errorMessage);
                    }
                });
            });

            // "Set Infinite Qty" button (preorder table only).
            // It ONLY changes the screen: it sets the quantity dropdown next to every selected product to 999
            // (= unlimited) on all weekdays of the table that is shown now (= the selected location).
            // Nothing is saved or sent anywhere, the admin still presses "Save All" to store the change.
            // Empty product slots are skipped (they keep their default quantity). If no product is selected at
            // all (no location chosen, or the location has no preorder products yet) there is nothing to set,
            // so a small popup says so. The popup uses SweetAlert2 (Swal) instead of alert(), because phone
            // webviews inside Shopify often never display native popups, while Swal is drawn inside the page.
            $(document).on('click', '.set_infinite_qty_btn', function() {
                const inventoryType = $(this).data('inventory-type');

                // Each product slot is a pair: a product dropdown (.nProductId) and a quantity dropdown
                // (.nQuantity). They sit in the same order inside a weekday row, so the Nth product
                // dropdown belongs to the Nth quantity dropdown.
                let $quantitySelectsToSet = $();
                $(`table[data-inventory-type="${inventoryType}"] tbody tr`).each(function() {
                    const $quantitySelects = $(this).find('.nQuantity');

                    $(this).find('.nProductId').each(function(index) {
                        if ($(this).val()) {
                            $quantitySelectsToSet = $quantitySelectsToSet.add($quantitySelects.eq(index));
                        }
                    });
                });

                if ($quantitySelectsToSet.length === 0) {
                    Swal.fire({
                        icon: 'info',
                        title: 'Nothing to set',
                        text: 'Select a location that has preorder products first.',
                        confirmButtonText: 'Close'
                    });
                    return;
                }

                $quantitySelectsToSet.val('999');
            });

            // The request that is fetching a location's products right now (or the last finished one).
            let listRequest = null;

            // Lock (true) or unlock (false) everything below the location dropdown. The lock sits on the fieldset
            // around the tables and not on each button, because a request that finishes in the meantime switches
            // its own buttons back on. Inside a locked fieldset they stay locked anyway.
            function setListLocked(locked) {
                $('#location_products_lists').prop('disabled', locked);
            }

            // Fetch the chosen location's products and show them in the tables.
            // Locked from here until the tables are filled, see the fieldset in the HTML above.
            function LoadList(){
                const location = $('#strFilterLocation').val();

                // The admin switched the location again before the last answer came: drop that older request,
                // otherwise its late answer would put the wrong location's products into the tables.
                if (listRequest) {
                    listRequest.abort();
                }

                setListLocked(true);
                $('#location_list_loading_icon').addClass('show');

                listRequest = $.ajax({
                    url: "{{ route('getLocationsProductsJSON') }}",
                    type: "GET",
                    data: {
                        "_token": "{{ csrf_token() }}",
                        "strFilterLocation": location,
                        "inventory_type": "all" // Request data for all three inventory types
                    },
                    cache:false,
                    dataType:"json",
                    success:function(response){
                        // Clear existing selections in all three tables
                        // Reset product selections to empty and quantities to default value of 8
                        $(`table[data-inventory-type="immediate"] select.nProductId`).val('');
                        $(`table[data-inventory-type="immediate"] select.nQuantity`).val(8);
                        $(`table[data-inventory-type="preorder"] select.nProductId`).val('');
                        $(`table[data-inventory-type="preorder"] select.nQuantity`).val(8);
                        $(`table[data-inventory-type="snacks_and_drinks"] select.nProductId`).val('');
                        $(`table[data-inventory-type="snacks_and_drinks"] select.nQuantity`).val(8);

                        // Process data for all three inventory types
                        // Each inventory type has its own metafield in Shopify
                        if (response.data) {
                            if (response.data.immediate) {
                                populateTable(response.data.immediate, 'immediate');
                            }
                            if (response.data.preorder) {
                                populateTable(response.data.preorder, 'preorder');
                            }
                            if (response.data.snacks_and_drinks) {
                                populateTable(response.data.snacks_and_drinks, 'snacks_and_drinks');
                            }

                            // Now the tables really show the chosen location, so saving is safe again.
                            setListLocked(false);
                        }
                    },
                    error: function (request, status, error) {
                        // We dropped this request ourselves above, the newer one is already loading.
                        if (status === 'abort') {
                            return;
                        }

                        const errorMessage = resolveAjaxErrorMessage(request, "An error occurred while loading data.");
                        console.error('Error fetching data:', errorMessage, request);

                        // The tables do not show the chosen location, so they stay locked. Choosing the SAME location
                        // again does not reload it (the dropdown did not change), that is why there is a Try again button.
                        Swal.fire({
                            icon: 'error',
                            title: 'Unable to load the products',
                            text: `Saving is locked until the list has loaded. Please check your connection and try again. (${errorMessage})`,
                            confirmButtonText: 'Try again',
                            showCancelButton: true,
                            cancelButtonText: 'Close'
                        }).then(function (result) {
                            if (result.isConfirmed) {
                                LoadList();
                            }
                        });
                    },
                    complete: function () {
                        $('#location_list_loading_icon').removeClass('show');
                    }
                });
            }

            function populateTable(dataArray, inventoryType){
                // Group data by day
                const dataByDay = dataArray.reduce((acc, item) => {
                    acc[item.day] = acc[item.day] || [];
                    acc[item.day].push(item);
                    return acc;
                }, {});

                for (const day in dataByDay) {
                    const dayData = dataByDay[day];
                    let productIndex = 0;

                    // Get the row for the current day
                    const $row = $(`table[data-inventory-type="${inventoryType}"] tr.${day}`);
                    const $currentButtonTd = $row.find('td.action-column');

                    // For 'preorder' and 'snacks_and_drinks' inventory types, dynamically add cells if needed
                    // These inventory types allow unlimited products per day unlike 'immediate' which is limited to 4
                    if (inventoryType === 'preorder' || inventoryType === 'snacks_and_drinks') {
                        let currentProductCells = $row.find('td.product-cell').length;
                        const productCount = dayData.length;

                        // Add cells if necessary
                        while (currentProductCells < productCount) {
                            // Clone existing product and quantity cells
                            let $lastProductTd = $row.find('td.product-cell').last();
                            let $lastQuantityTd = $row.find('td.quantity-cell').last();

                            let newProductTd = $lastProductTd.clone(true, true);
                            let newQuantityTd = $lastQuantityTd.clone(true, true);

                            // Reset the cloned select values
                            newProductTd.find('select').val('');
                            newQuantityTd.find('select.nQuantity').val(8);

                            // Update the name attributes
                            newProductTd.find('select').attr('name', 'nProductId[' + day + '][]');
                            newQuantityTd.find('select.nQuantity').attr('name', 'nQuantity[' + day + '][]');

                            // Insert the cloned cells before the 'Add Product' button cell
                            newProductTd.insertBefore($currentButtonTd);
                            newQuantityTd.insertBefore($currentButtonTd);

                            currentProductCells++;
                        }
                    }

                    // Now populate the cells with data
                    dayData.forEach(item => {
                        // For 'immediate' inventory type, limit to 4 products
                        if (inventoryType === 'immediate' && productIndex >= 4) {
                            // Skip extra products
                            return;
                        }

                        // Find the correct product and quantity selects
                        const productSelect = $row.find('.nProductId').eq(productIndex);
                        const quantitySelect = $row.find('.nQuantity').eq(productIndex);

                        // Set selected values
                        productSelect.val(item.product_id);
                        quantitySelect.val(item.quantity);

                        productIndex++;
                    });
                }

                // For 'preorder' and 'snacks_and_drinks' inventory types, update headers to reflect dynamic product columns
                if (inventoryType === 'preorder' || inventoryType === 'snacks_and_drinks') {
                    updateHeaders($(`table[data-inventory-type="${inventoryType}"]`));
                }
            }


            // Load data for both inventory types initially
            if (typeof window.waitForShopifySessionToken === 'function') {
                window.waitForShopifySessionToken(function() {
                    LoadList();
                });
            } else {
                // Fallback for safety if shared helper is unavailable for any reason.
                LoadList();
            }
        });
    </script>
@endsection
