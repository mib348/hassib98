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

    /* Dates and button texts never break in the middle ("24-12-" / "2026"). */
    .quick-set-today-date,
    .quick-set-yesterday-date,
    .quick-set-delete-btn {
        white-space: nowrap;
    }

    /* EXCLUDE SWITCH: the label wraps the switch, so tapping the word "Exclude" (phones) works too.
       Bootstrap pulls a switch to the left with a negative margin; that is reset here because
       the switch sits alone in its own table cell. */
    .quick-set-exclude-label {
        display: inline-flex;
        align-items: center;
        gap: 0.5rem;
        min-height: 0;
        margin: 0;
        padding: 0;
        vertical-align: middle;
    }

    .quick-set-exclude-label .form-check-input {
        float: none;
        width: 2.5em;
        height: 1.25em;
        margin: 0;
        cursor: pointer;
    }

    /* PHONES: six columns do not fit, so every table row is drawn as its own card:
           1  Berlin Station       Exclude (switch)
           Today 8          |         Yesterday 3
           [Delete Today]   |         [Delete Yesterday]
       It is the same HTML table, only laid out differently, so the scripts below do not care.
       td:nth-child(n) = the column: 1 number, 2 location, 3 exclude, 4 today, 5 yesterday, 6 action.
       44px is the usual minimum height for a comfortable finger tap. */
    @media (max-width: 767.98px) {
        .quick-set-table,
        .quick-set-table tbody {
            display: block;
        }

        .quick-set-table thead {
            display: none;
        }

        .quick-set-table tr {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            align-items: center;
            gap: 0.25rem 0.5rem;
            margin-bottom: 0.75rem;
            padding: 0.5rem 0.75rem 0.75rem;
            border: 1px solid #dee2e6;
            border-radius: 0.5rem;
        }

        .quick-set-table tr:last-child {
            margin-bottom: 0;
        }

        /* No cell background and no grey stripes (Bootstrap draws them as box-shadow): they would
           look patchy in a card and the location's cell would cover the number next to it. */
        .quick-set-table td {
            padding: 0;
            border: 0;
            background: none;
            box-shadow: none;
        }

        /* Number, location and switch share the first card line. The location's side paddings
           leave room for the other two, so a long name wraps instead of running under them. */
        .quick-set-table td:nth-child(1) {
            grid-area: 1 / 1;
        }

        .quick-set-table td:nth-child(2) {
            grid-area: 1 / 1 / 2 / 3;
            padding: 0 7.25rem 0 2.25rem;
            font-weight: 600;
            overflow-wrap: anywhere;
        }

        .quick-set-table td:nth-child(3) {
            grid-area: 1 / 2;
            justify-self: end;
        }

        /* The buttons, or the "No quick-set locations" message, use the full card width. */
        .quick-set-table td:nth-child(6),
        .quick-set-table td[colspan] {
            grid-column: 1 / -1;
        }

        .quick-set-exclude-label {
            min-height: 44px;
        }

        /* The column headings are hidden here, so each badge gets its day ("today") in front,
           and the whole half of the card opens the product list, not only the small badge. */
        .quick-set-total-btn {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            width: 100%;
            min-height: 44px;
        }

        .quick-set-total-btn::before {
            content: attr(data-day);
            text-transform: capitalize;
        }

        .quick-set-total {
            min-width: 0;
        }

        .quick-set-delete-btn,
        .quick-set-delete-all-btn {
            flex: 1 1 0;
            min-height: 44px;
            white-space: normal;
        }

        /* The info sign follows the last word of the title instead of dropping to its own line. */
        .quick-set-summary .admin-help-label {
            display: block;
        }

        /* One full-width line per Delete All button, with its info sign next to it. */
        .quick-set-delete-all {
            flex: 1 1 100%;
        }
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
                <p class="text-muted small mb-0">Switch on Exclude for every location that Delete All should skip.</p>
            </div>

            <div class="d-flex flex-wrap align-items-center gap-2">
                <div class="d-flex align-items-center quick-set-delete-all">
                    <button type="button" class="btn btn-danger quick-set-delete-all-btn" data-day="today">
                        Delete All Today
                    </button>
                    @include('partials.admin_help_tooltip', ['text' => 'Delete every immediate inventory quantity stored for today across all locations shown in this quick-set screen, except the excluded locations.'])
                </div>
                <div class="d-flex align-items-center quick-set-delete-all">
                    <button type="button" class="btn btn-outline-danger quick-set-delete-all-btn" data-day="yesterday">
                        Delete All Yesterday
                    </button>
                    @include('partials.admin_help_tooltip', ['text' => 'Delete what is left of yesterday\'s immediate inventory across all locations shown in this quick-set screen, except the excluded locations, so customers can no longer buy yesterday\'s items there. Today\'s inventory stays as it is.'])
                </div>
                <div class="spinner-border spinner-border-sm text-danger quick-set-loading" id="quick_set_loading" role="status"></div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table table-bordered table-striped table-hover align-middle mb-0 quick-set-table">
                <thead>
                    <tr>
                        {{-- Running row number (1, 2, 3 ...) so locations are easy to count and refer to --}}
                        <th>#</th>
                        <th>Location</th>
                        <th>
                            <span class="admin-help-label flex-nowrap">Exclude
                                @include('partials.admin_help_tooltip', ['text' => 'On: Delete All Today and Delete All Yesterday skip this location, so its inventory stays on sale. Off: Delete All deletes it too. The switch is saved right away and stays on until you switch it off. The location\'s own Delete buttons always work.'])
                            </span>
                        </th>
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
                            {{-- Exclude switch. autocomplete="off" stops the browser from restoring an old switch position
                                 after a reload, so the switch always shows what is really saved. --}}
                            <td>
                                <label class="form-check form-switch quick-set-exclude-label">
                                    <input
                                        class="form-check-input quick-set-exclude-switch"
                                        type="checkbox"
                                        role="switch"
                                        autocomplete="off"
                                        data-location-id="{{ $row['id'] }}"
                                        aria-label="Exclude {{ $row['location'] }} from Delete All"
                                        @checked($row['excluded'])
                                    >
                                    <span class="d-md-none">Exclude</span>
                                </label>
                            </td>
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
                                <div class="d-flex flex-wrap flex-lg-nowrap justify-content-end gap-2">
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
                            <td colspan="6" class="text-center text-muted py-4">No quick-set locations are available.</td>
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
            // How many Exclude switches are being saved at this moment (see the switch handler at the end).
            let pendingExcludeSaves = 0;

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

            // The Exclude switch cell of the table, the same HTML Blade prints on page load.
            function buildExcludeCell(safeLocation, row) {
                return `
                    <td>
                        <label class="form-check form-switch quick-set-exclude-label">
                            <input
                                class="form-check-input quick-set-exclude-switch"
                                type="checkbox"
                                role="switch"
                                autocomplete="off"
                                data-location-id="${Number(row.id)}"
                                aria-label="Exclude ${safeLocation} from Delete All"
                                ${row.excluded ? 'checked' : ''}
                            >
                            <span class="d-md-none">Exclude</span>
                        </label>
                    </td>
                `;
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
                    $tbody.html('<tr><td colspan="6" class="text-center text-muted py-4">No quick-set locations are available.</td></tr>');
                    return;
                }

                const html = currentRows.map(function (row, index) {
                    const safeLocation = escapeHtml(row.location);

                    return `
                        <tr>
                            <td>${index + 1}</td>
                            <td>${safeLocation}</td>
                            ${buildExcludeCell(safeLocation, row)}
                            ${buildTotalCell(safeLocation, 'today', row.total_quantity)}
                            ${buildTotalCell(safeLocation, 'yesterday', row.yesterday_total_quantity)}
                            <td>
                                <div class="d-flex flex-wrap flex-lg-nowrap justify-content-end gap-2">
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
                $('.quick-set-exclude-switch').prop('disabled', isBusy);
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

            // location = one row's own delete button, null = a Delete All button.
            function resetInventory(location, day) {
                let confirmText = `Delete ${day}'s immediate inventory for ${location}?`;

                if (!location) {
                    // Name the excluded locations in the question, so a forgotten (or missing) Exclude
                    // switch is noticed before anything is deleted.
                    const excludedLocations = currentRows.filter(function (row) {
                        return row.excluded;
                    }).map(function (row) {
                        return row.location;
                    });

                    if (excludedLocations.length > 0 && excludedLocations.length === currentRows.length) {
                        Swal.fire({
                            icon: 'info',
                            title: 'Nothing to delete',
                            text: 'Every location is excluded. Switch Exclude off for the locations you want to delete.',
                            confirmButtonText: 'Close'
                        });
                        return;
                    }

                    confirmText = excludedLocations.length === 0
                        ? `Delete ${day}'s immediate inventory for all ${currentRows.length} listed locations?`
                        : `Delete ${day}'s immediate inventory for ${currentRows.length - excludedLocations.length} of ${currentRows.length} locations? Nothing is deleted for the excluded locations: ${excludedLocations.join(', ')}.`;
                }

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

            // EXCLUDE SWITCH: saved right away through the existing personal_notepad.store route
            // (one key -> 'Y'/'N' row per location), because Delete All reads the saved switches
            // on the server. All delete buttons stay locked until every switch is saved, so a
            // quick "switch on Exclude, press Delete All" can never delete the location just switched on.
            $(document).on('change', '.quick-set-exclude-switch', function () {
                const $switch = $(this);
                const excluded = $switch.is(':checked');
                const row = currentRows.find(function (currentRow) {
                    return Number(currentRow.id) === Number($switch.data('location-id'));
                });

                pendingExcludeSaves++;
                $switch.prop('disabled', true);
                $('.quick-set-delete-all-btn, .quick-set-delete-btn').prop('disabled', true);

                $.ajax({
                    url: "{{ route('personal_notepad.store') }}",
                    type: 'POST',
                    dataType: 'json',
                    data: {
                        _token: '{{ csrf_token() }}',
                        personal_notepad_key: `{{ \App\Models\PersonalNotepad::QUICK_SET_EXCLUDE_LOCATION }}${row.id}`,
                        personal_notepad: excluded ? 'Y' : 'N'
                    },
                    success: function () {
                        row.excluded = excluded;
                    },
                    error: function (xhr) {
                        // Not saved: put the switch back, so it never shows a protection that does not exist.
                        $switch.prop('checked', !excluded);
                        Swal.fire({
                            icon: 'error',
                            title: 'Exclude was not saved',
                            text: `${row.location}: ${resolveAjaxErrorMessage(xhr, 'Unknown error')}. Please reload the page and try again.`,
                            confirmButtonText: 'Close'
                        });
                    },
                    complete: function () {
                        pendingExcludeSaves--;
                        $switch.prop('disabled', false);
                        $('.quick-set-delete-all-btn, .quick-set-delete-btn').prop('disabled', pendingExcludeSaves > 0);
                    }
                });
            });
        });
    </script>
@endsection
