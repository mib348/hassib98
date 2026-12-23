@extends('shopify-app::layouts.default')

@section('styles')
<style>
    .quick-set-summary {
        border: 1px solid #dee2e6;
        border-radius: 0.75rem;
        background: #fff;
    }

    .quick-set-total {
        min-width: 56px;
        display: inline-block;
    }

    .quick-set-total-btn {
        cursor: pointer;
    }

    .quick-set-total-btn:disabled {
        cursor: not-allowed;
        opacity: 0.65;
    }

    .quick-set-product-row {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 0.75rem;
    }

    .quick-set-loading {
        display: none;
    }

    .quick-set-loading.show {
        display: inline-block;
    }
</style>
@endsection

@section('content')
@include('partials.app_nav')

<s-page heading="Location Products Quick Set">
    @include('partials.app_page_actions', ['primaryAction' => ['label' => 'Location Products', 'path' => '/location_products']])
</s-page>

<div class="container-fluid p-2">
    <div class="quick-set-summary p-3 p-md-4">
        <div class="admin-help-row">
            <span class="fw-semibold">Page help</span>
            @include('partials.admin_help_tooltip', ['text' => 'This screen is for fast same-day cleanup of immediate inventory. Use it to inspect today and yesterday totals by location and remove products or reset a location without editing the full weekday tables.'])
        </div>
        <div class="d-flex flex-column flex-md-row justify-content-between align-items-md-center gap-3 mb-3">
            <div>
                <h5 class="mb-1 admin-help-label">Today and Yesterday Immediate Inventory
                    @include('partials.admin_help_tooltip', ['text' => 'The badge totals show today\'s immediate inventory and what is left of yesterday\'s, which customers can still buy as yesterday\'s items. Click a badge to inspect the product list behind that total for one location.'])
                </h5>
                <p class="text-muted mb-0">
                    Day: <strong id="quick_set_day_label">{{ $todayDay }}</strong>,
                    date: <strong id="quick_set_date_label">{{ $todayDate }}</strong>
                </p>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <button type="button" class="btn btn-danger quick-set-delete-all-btn" data-day="today">
                    Delete All Today
                </button>
                @include('partials.admin_help_tooltip', ['text' => 'Delete every immediate inventory quantity stored for today across all locations shown in this quick-set screen.'])
                <button type="button" class="btn btn-outline-danger quick-set-delete-all-btn" data-day="yesterday">
                    Delete All Yesterday
                </button>
                @include('partials.admin_help_tooltip', ['text' => 'Delete what is left of yesterday\'s immediate inventory across all locations shown in this quick-set screen, so customers can no longer buy yesterday\'s items. Today\'s inventory stays as it is.'])
                <div class="spinner-border spinner-border-sm text-danger quick-set-loading" id="quick_set_loading" role="status"></div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-striped table-hover align-middle mb-0">
                <thead>
                    <tr>
                        {{-- Running row number (1, 2, 3 ...) so locations are easy to count and refer to --}}
                        <th>#</th>
                        <th>Location</th>
                        <th>Today (<span class="quick-set-today-date">{{ $todayDate }}</span>)</th>
                        <th>Yesterday (<span class="quick-set-yesterday-date">{{ $yesterdayDate }}</span>)</th>
                        <th class="text-end">Action</th>
                    </tr>
                </thead>
                <tbody id="quick_set_rows">
                    @forelse($rows as $row)
                        <tr>
                            {{-- $loop->iteration is Blade's own row counter and starts at 1 --}}
                            <td>{{ $loop->iteration }}</td>
                            <td>{{ $row['location'] }}</td>
                            {{-- One badge per day. data-day tells the click handlers which day is meant --}}
                            @foreach(['today' => $row['total_quantity'], 'yesterday' => $row['yesterday_total_quantity']] as $inventoryDay => $totalQuantity)
                                <td>
                                    <button
                                        type="button"
                                        class="border-0 bg-transparent p-0 quick-set-total-btn"
                                        data-location="{{ $row['location'] }}"
                                        data-day="{{ $inventoryDay }}"
                                        aria-label="View {{ $inventoryDay }} immediate inventory products for {{ $row['location'] }}"
                                    >
                                        <span class="badge {{ $inventoryDay === 'today' ? 'text-bg-primary' : 'text-bg-secondary' }} quick-set-total">{{ $totalQuantity }}</span>
                                    </button>
                                </td>
                            @endforeach
                            <td>
                                <div class="d-flex flex-wrap justify-content-end gap-2">
                                    <button
                                        type="button"
                                        class="btn btn-danger btn-sm quick-set-delete-btn"
                                        data-location="{{ $row['location'] }}"
                                        data-day="today"
                                    >
                                        Delete Today
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-outline-danger btn-sm quick-set-delete-btn"
                                        data-location="{{ $row['location'] }}"
                                        data-day="yesterday"
                                    >
                                        Delete Yesterday
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">No quick-set locations are available.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<div class="modal" tabindex="-1" id="quick_set_products_modal">
    <div class="modal-dialog modal-dialog-scrollable">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="quick_set_products_modal_label">Today Immediate Inventory Products</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body" id="quick_set_products_modal_body"></div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endsection

@section('scripts')
    @parent
    @include('partials.app_navigation')
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script type="text/javascript">
        $(function () {
            const resetUrl = "{{ route('location_products.quick_set.reset_today') }}";
            const shopDomain = @json($shopDomain ?? '');
            const shopifyAdminProductBaseUrl = @json(($shopDomain ?? '') !== '' ? "https://{$shopDomain}/admin/products/" : '');
            let currentRows = @json($rows);

            if (!Array.isArray(currentRows)) {
                currentRows = [];
            }

            function resolveAjaxErrorMessage(xhr, fallbackMessage) {
                const response = xhr && xhr.responseJSON ? xhr.responseJSON : null;

                if (response && response.message) {
                    return response.message;
                }

                if (xhr && xhr.statusText) {
                    return xhr.statusText;
                }

                return fallbackMessage;
            }

            function escapeHtml(value) {
                return $('<div>').text(value ?? '').html();
            }

            function getRowByLocation(location) {
                return currentRows.find(function (row) {
                    return row.location === location;
                }) || null;
            }

            function buildProductUrl(productId) {
                if (!shopifyAdminProductBaseUrl || !productId) {
                    return '';
                }

                return `${shopifyAdminProductBaseUrl}${productId}`;
            }

            // The modal reads from the latest response payload so the drilldown
            // always matches the badge count shown in the table.
            // "day" is today or yesterday: each day has its own product list in the row.
            function openProductsModal(location, day) {
                const row = getRowByLocation(location);
                const dayProducts = row ? (day === 'yesterday' ? row.yesterday_products : row.products) : [];
                const products = Array.isArray(dayProducts) ? dayProducts : [];

                $('#quick_set_products_modal_label').text(`${location} Products (${day})`);

                if (products.length === 0) {
                    $('#quick_set_products_modal_body').html(
                        `<p class="text-muted mb-0">No immediate inventory products found for this location ${day}.</p>`
                    );
                    $('#quick_set_products_modal').modal('show');
                    return;
                }

                const html = products.map(function (product) {
                    const productId = Number(product.product_id || 0);
                    const productTitle = escapeHtml(product.title || `Product #${productId}`);
                    const productQuantity = Number(product.quantity || 0);
                    const productUrl = buildProductUrl(productId);
                    const productLabel = productUrl
                        ? `<a href="${escapeHtml(productUrl)}" target="_blank" rel="noopener noreferrer">${productTitle}</a>`
                        : `<span>${productTitle}</span>`;

                    return `
                        <div class="list-group-item">
                            <div class="quick-set-product-row">
                                ${productLabel}
                                <span class="badge text-bg-primary">${productQuantity}</span>
                            </div>
                        </div>
                    `;
                }).join('');

                $('#quick_set_products_modal_body').html(`<div class="list-group list-group-flush">${html}</div>`);
                $('#quick_set_products_modal').modal('show');
            }

            // One badge cell of the table, the same HTML Blade prints on page load.
            function buildTotalCell(safeLocation, day, totalQuantity) {
                return `
                    <td>
                        <button
                            type="button"
                            class="border-0 bg-transparent p-0 quick-set-total-btn"
                            data-location="${safeLocation}"
                            data-day="${day}"
                            aria-label="View ${day} immediate inventory products for ${safeLocation}"
                        >
                            <span class="badge ${day === 'today' ? 'text-bg-primary' : 'text-bg-secondary'} quick-set-total">${Number(totalQuantity || 0)}</span>
                        </button>
                    </td>
                `;
            }

            // Rebuild the table after every delete so the UI always reflects the
            // server's current totals and stays safe for repeated top-to-bottom use.
            // The "#" column is drawn here too, otherwise the numbers would vanish
            // after the first delete. "index" starts at 0, so we add 1.
            function renderRows(rows) {
                const $tbody = $('#quick_set_rows');
                currentRows = Array.isArray(rows) ? rows : [];

                if (currentRows.length === 0) {
                    $tbody.html('<tr><td colspan="5" class="text-center text-muted py-4">No quick-set locations are available.</td></tr>');
                    return;
                }

                const html = currentRows.map(function (row, index) {
                    const safeLocation = escapeHtml(row.location);

                    return `
                        <tr>
                            <td>${index + 1}</td>
                            <td>${safeLocation}</td>
                            ${buildTotalCell(safeLocation, 'today', row.total_quantity)}
                            ${buildTotalCell(safeLocation, 'yesterday', row.yesterday_total_quantity)}
                            <td>
                                <div class="d-flex flex-wrap justify-content-end gap-2">
                                    <button
                                        type="button"
                                        class="btn btn-danger btn-sm quick-set-delete-btn"
                                        data-location="${safeLocation}"
                                        data-day="today"
                                    >
                                        Delete Today
                                    </button>
                                    <button
                                        type="button"
                                        class="btn btn-outline-danger btn-sm quick-set-delete-btn"
                                        data-location="${safeLocation}"
                                        data-day="yesterday"
                                    >
                                        Delete Yesterday
                                    </button>
                                </div>
                            </td>
                        </tr>
                    `;
                }).join('');

                $tbody.html(html);
            }

            function setBusyState(isBusy) {
                $('#quick_set_loading').toggleClass('show', isBusy);
                $('.quick-set-delete-all-btn').prop('disabled', isBusy);
                $('.quick-set-delete-btn').prop('disabled', isBusy);
                $('.quick-set-total-btn').prop('disabled', isBusy);
            }

            function submitResetInventory(location, day) {
                setBusyState(true);

                $.ajax({
                    url: resetUrl,
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        _token: '{{ csrf_token() }}',
                        location: location || '',
                        inventory_day: day
                    },
                    success: function (response) {
                        if (response.day) {
                            $('#quick_set_day_label').text(response.day);
                        }

                        if (response.date) {
                            $('#quick_set_date_label, .quick-set-today-date').text(response.date);
                        }

                        if (response.yesterday_date) {
                            $('.quick-set-yesterday-date').text(response.yesterday_date);
                        }

                        renderRows(response.rows || []);
                        Swal.fire({
                            icon: 'success',
                            title: 'Deleted',
                            text: response.message || 'Immediate inventory was deleted successfully.',
                            confirmButtonText: 'Close'
                        });
                    },
                    error: function (xhr) {
                        const errorMessage = resolveAjaxErrorMessage(
                            xhr,
                            `Unable to delete ${day} immediate inventory.`
                        );

                        Swal.fire({
                            icon: 'error',
                            title: 'Unable to delete',
                            text: errorMessage,
                            confirmButtonText: 'Close'
                        });
                    },
                    complete: function () {
                        setBusyState(false);
                    }
                });
            }

            function resetInventory(location, day) {
                const confirmText = location
                    ? `Delete ${day}'s immediate inventory for ${location}?`
                    : `Delete ${day}'s immediate inventory for all listed locations?`;

                Swal.fire({
                    icon: 'warning',
                    title: `Delete ${day} inventory`,
                    text: confirmText,
                    showCancelButton: true,
                    confirmButtonText: 'Delete',
                    cancelButtonText: 'Cancel',
                    confirmButtonColor: '#dc3545',
                    reverseButtons: true
                }).then(function (result) {
                    if (result.isConfirmed) {
                        submitResetInventory(location, day);
                    }
                });
            }

            $(document).on('click', '.quick-set-total-btn', function () {
                openProductsModal($(this).data('location'), $(this).data('day'));
            });

            $(document).on('click', '.quick-set-delete-btn', function () {
                resetInventory($(this).data('location'), $(this).data('day'));
            });

            $(document).on('click', '.quick-set-delete-all-btn', function () {
                resetInventory(null, $(this).data('day'));
            });
        });
    </script>
@endsection
