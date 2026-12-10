@php
    // Shopify adds one or more of these query values when the page is opened
    // inside Admin. A direct URL has none of them and must avoid App Bridge.
    $techAdminEmbedded = ! request()->attributes->get('master_frame') && ((int) request('menu') === 1
        || request()->filled('shop')
        || request()->filled('host')
        || request()->boolean('embedded'));

    // Which version of the page to render:
    // - Embedded in the Shopify admin: the full page shell. No password form here,
    //   because the browser blocks our session cookie inside Shopify's iframe (a
    //   sign-in could never stick; it failed with "419 Page Expired"). The shell
    //   holds no data: every row and every command goes through the endpoints,
    //   which only answer requests carrying a valid Shopify session token.
    // - Everywhere else: the full page only after the Master Admin password
    //   ($authenticated from TechAdminController@index), otherwise the sign-in card.
    $techAdminUnlocked = $techAdminEmbedded || $authenticated;
@endphp
@extends($techAdminEmbedded ? 'shopify-app::layouts.default' : 'layouts.app')

@section('styles')
<style>
    .tech-admin-status {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        min-width: 84px;
        padding: 0.2rem 0.55rem;
        border-radius: 999px;
        font-size: 0.8rem;
        font-weight: 600;
        text-transform: capitalize;
        letter-spacing: 0;
    }

    .tech-admin-status.online {
        background-color: #d1e7dd;
        color: #0f5132;
    }

    .tech-admin-status.offline,
    .tech-admin-status.stale {
        background-color: #f8d7da;
        color: #842029;
    }

    .tech-admin-status.unknown {
        background-color: #e2e3e5;
        color: #41464b;
    }

    .tech-admin-subtext {
        color: #6c757d;
        font-size: 0.8rem;
        line-height: 1.2;
        margin-top: 0.25rem;
    }

    .tech-admin-meta {
        color: #6c757d;
        font-size: 0.9rem;
    }

    .tech-admin-actions {
        display: inline-flex;
        align-items: center;
        flex-wrap: wrap;
        gap: 0.5rem;
    }

    /* Standalone mode: when this page is opened by direct URL (outside the
       embedded Shopify admin) the App Bridge components — the <s-app-nav>
       sidebar and the <s-page> title bar with its "App pages" menu — have no
       admin chrome to render into, so they collapse into bare, duplicated link
       lists. Hide them whenever we are NOT inside the Shopify admin iframe; the
       actual page content (help, banner, table) is untouched. The marker class
       on <html> is set by the tiny inline script at the top of the content. */
    html.tech-admin-standalone s-app-nav,
    html.tech-admin-standalone s-page {
        display: none !important;
    }

    /* Plain heading used ONLY in standalone mode; embedded mode keeps the native
       <s-page heading> above instead, so this stays hidden there. */
    .tech-admin-standalone-heading {
        display: none;
    }

    html.tech-admin-standalone .tech-admin-standalone-heading {
        display: block;
    }

    /* Make the page's help tooltips easy to read: honour the line breaks in the
       tooltip text, left-align it, and allow a slightly wider box so the bulleted
       help renders as tidy lines instead of one tall run-on column. Scoped to this
       page because these styles only load with the Tech Admin view. */
    .tooltip-inner {
        white-space: pre-line;
        text-align: left;
        max-width: 320px;
        /* A little more breathing room so the bullet lines and the blank lines
           between paragraphs are easy to read. */
        padding: 0.5rem 0.75rem;
        line-height: 1.45;
    }

    /* SIGN-IN SCREEN (only rendered when nobody is signed in).
       The screen covers the whole visible window (position: fixed + inset: 0),
       so the card sits in the true middle of the page on every device and in
       both layouts, whatever the layout itself puts above the content.
       - display: flex + the card's "margin: auto" centres it both ways. Unlike
         align-items: center, margin: auto never cuts off the top of the card
         when the window is shorter than the card (landscape phone, open
         on-screen keyboard); the screen simply scrolls instead (overflow-y).
       - padding: 1rem keeps a 16px gap so the card never touches the screen
         edges on phones.
       - The light Bootstrap background makes the white card stand out. */
    .tech-admin-login-screen {
        position: fixed;
        inset: 0;
        z-index: 1030;
        display: flex;
        overflow-y: auto;
        padding: 1rem;
        background-color: var(--bs-tertiary-bg);
    }

    /* The card fills a phone's width but stops at a comfortable reading width
       (26rem ~ 416px) on tablets and desktops. */
    .tech-admin-login {
        width: min(100%, 26rem);
        margin: auto;
    }

    /* 44px is the minimum comfortable touch-target height on phones. */
    .tech-admin-login .form-control,
    .tech-admin-login .btn {
        min-height: 44px;
    }

    /* DEVICE COMMANDS BAR: "Device commands (i)" heading, location count and the
       three bulk buttons, all inside one flexible, wrapping container. */
    .tech-admin-command-bar {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        gap: 0.5rem;
    }

    /* "margin-right: auto" pushes everything after the heading (the location
       count) to the far right of the same line. */
    .tech-admin-command-bar > .admin-help-row {
        margin: 0 auto 0 0;
    }

    /* Phones: every bulk button takes a whole line (full width = easy to tap). */
    @media (max-width: 575.98px) {
        .tech-admin-command-bar .js-tech-bulk-command {
            flex: 0 0 100%;
        }
    }

    /* 576px and wider: the heading fills its own line (as before), and the
       count + buttons sit together, right-aligned, on the next line. */
    @media (min-width: 576px) {
        .tech-admin-command-bar > .admin-help-row {
            flex: 0 0 100%;
            margin-bottom: 0.25rem;
        }

        .tech-admin-command-count {
            margin-left: auto;
        }
    }

    /* PHONE LAYOUT OF THE PI STATUS TABLE (screens narrower than 768px).
       The table has 14 columns, far too wide for a phone (it needed long sideways
       scrolling). On phones each location row is turned into its own "card":
       - the header row is hidden,
       - every row becomes a bordered box, every cell becomes one line inside it,
       - each line shows its column name on the left (taken from the cell's
         data-label, which renderRow() copies from the table header) and the
         value on the right.
       Laptops/tablets (768px and wider) keep the normal table untouched. */
    @media (max-width: 767.98px) {
        #techAdminTable thead {
            display: none;
        }

        #techAdminTable,
        #techAdminTable tbody,
        #techAdminTable tr,
        #techAdminTable td {
            display: block;
            width: 100%;
        }

        /* One card per location, with a small gap between cards. */
        #techAdminTable tbody tr {
            margin-bottom: 0.75rem;
            border: 1px solid var(--bs-border-color);
            border-radius: 0.5rem;
            overflow: hidden;
        }

        /* One line per value: label left, value right; long values wrap.
           flex-end keeps values that have several parts (App Status badge +
           version) grouped together on the right; the label is pushed left by
           its own "margin-right: auto" below. */
        #techAdminTable td {
            display: flex;
            justify-content: flex-end;
            align-items: center;
            gap: 0.75rem;
            text-align: right;
            border-width: 0 0 1px 0;
            overflow-wrap: anywhere;
        }

        #techAdminTable td:last-child {
            border-bottom-width: 0;
        }

        /* The column name in front of each value (from data-label). */
        #techAdminTable td[data-label]::before {
            content: attr(data-label);
            flex: 0 0 40%;
            margin-right: auto;
            font-weight: 600;
            text-align: left;
        }

        /* "Device Commands": label on its own line, buttons underneath,
           wrapping across the full card width. */
        #techAdminTable td.tech-admin-commands-cell {
            flex-direction: column;
            align-items: stretch;
            text-align: left;
        }

        #techAdminTable td.tech-admin-commands-cell::before {
            flex-basis: auto;
        }

        /* Message rows ("Loading..." / "No locations...") have no label: centre them. */
        #techAdminTable td:not([data-label]) {
            justify-content: center;
            text-align: center;
        }
    }
</style>
@endsection

@section('content')
{{-- Apply standalone styling before parsing the content. Master Admin also
     uses an iframe, so window.top alone cannot identify the Shopify layout. --}}
<script>
    if (@json(! $techAdminEmbedded) || window.self === window.top) {
        document.documentElement.classList.add('tech-admin-standalone');
    }
</script>

@if(! request()->attributes->get('master_frame'))
@include('partials.app_nav')

<s-page heading="Tech Admin">
    @include('partials.app_page_actions', ['primaryAction' => ['label' => 'Location Order Overview', 'path' => '/orders']])
</s-page>
@endif

{{-- PASSWORD PROTECTION ($techAdminUnlocked is set at the top of this file)
     true  = embedded in Shopify (data protected by the Shopify session token), or
             signed in with the shared Master Admin password -> real page below.
     false = show ONLY the centred sign-in card (no table, no device buttons, no
             polling). The card carries its own "Tech Admin" title, so the plain
             heading below is only rendered on the real page.
     The form posts to /tech/admin/login with the current query string, so after
     signing in the user returns to this same page. --}}
@if($techAdminUnlocked)
{{-- Plain heading shown only in standalone mode (see the styles block); embedded
     mode uses the native <s-page heading="Tech Admin"> above. --}}
<h1 class="tech-admin-standalone-heading h4 px-2 pt-2 mb-0">Tech Admin</h1>

<div class="container-fluid p-2">
    <div class="admin-help-row">
        <span class="fw-semibold">Page help</span>
        @include('partials.admin_help_tooltip', ['text' => 'Monitors the latest Raspberry Pi status for each active location:
• Heartbeat and recent online state
• Ethernet / WiFi connection and internet speed
• CPU and vending-machine temperatures
• Lock and door-sensor state

Heartbeat: sent every 10 seconds
Internet strength: checked every 5 minutes'])
    </div>
    <div class="admin-help-row">
        <span class="fw-semibold">Pi status table</span>
        @include('partials.admin_help_tooltip', ['text' => 'Each row combines:
• the database location and store mapping
• the most recent Pi heartbeat stored in Laravel

Door Status column:
• prefers lock_status plus door_sensor_status from the Pi payload
• falls back to the older legacy door_status when needed'])
    </div>
    {{-- "Search location" box + PI Status filter (left) + last update / Logout (right).
         On phones the three parts stack; from the "sm" width (576px) search and PI Status
         sit side by side with last update / Logout on the next line; from "lg" (992px)
         all three share one line.
         Both filters only change which rows are SHOWN; bulk buttons still target
         every location. "Offline 7+ days" uses the server's long_offline flag
         (TechAdminController::LONG_OFFLINE_AFTER_SECONDS).
         The search box comes from the shared partial (same box as Drivers/Kitchen ADMIN);
         renderCurrentRows() below asks it which locations to show. --}}
    <div class="row g-2 align-items-end mb-2">
        @include('partials.admin_location_search', ['class' => 'col-12 col-sm-6 col-lg-3'])
        <div class="col-12 col-sm-6 col-lg-3">
            <label for="tech-admin-status-filter" class="form-label fw-bold admin-help-label">PI Status
                @include('partials.admin_help_tooltip', ['text' => 'Filter locations by PI Status:
• Online
• Offline
• Offline 7+ days: only offline locations that have sent nothing for more than 7 days, so a lasting problem stands out from a short internet drop
• Unknown: locations without a recorded Pi status
• All locations: every location'])
            </label>
            <select id="tech-admin-status-filter" class="form-select" aria-label="Filter locations by PI status">
                <option value="all" selected>All locations</option>
                <option value="online">Online</option>
                <option value="offline">Offline</option>
                <option value="offline_7_days">Offline 7+ days</option>
                <option value="unknown">Unknown</option>
            </select>
        </div>
        <div class="col-12 col-lg-6 d-flex justify-content-sm-end align-items-center gap-2">
            <span class="tech-admin-meta" id="tech-admin-last-updated">Last update: waiting for first refresh</span>
            {{-- Logout ends the shared admin sign-in for this browser (Master Admin too,
                 because both pages share one password session). Hidden inside the
                 Master Admin shell, which already has its own Logout button, and
                 inside Shopify, where access comes from the Shopify login instead. --}}
            @if(! request()->attributes->get('master_frame') && ! $techAdminEmbedded)
                <form method="POST" action="{{ route('tech_admin.logout', request()->query()) }}" class="m-0">
                    @csrf
                    <button type="submit" class="btn btn-sm btn-outline-secondary">Logout</button>
                </form>
            @endif
        </div>
    </div>
    {{-- "Device commands" heading + bulk command bar in ONE container
         (.tech-admin-command-bar, styles in the styles block above):
         - Phones (below 576px): row 1 = "Device commands (i)" on the left and
           "21 locations (i)" on the right; then each bulk button is its own
           full-width row (easy to tap).
         - 576px and wider: "Device commands (i)" on its own line, then the
           location count and the three buttons on one right-aligned line
           (the original laptop look).
         The count and its (i) share one wrapper so they always stay together;
         the (i) comes AFTER the count, so it shows on the right of the number. --}}
    <div class="tech-admin-command-bar mb-2">
        <div class="admin-help-row">
            <span class="fw-semibold">Device commands</span>
            @include('partials.admin_help_tooltip', ['text' => 'Buttons in each row:
• Check PI Response: sends the lightweight health check
• Test Internet: requests one manual speed test
• Open Door / Close Door: request that action from the Pi (the Pi must support these commands)
• Restart Device: requests a reboot

Only the selected location is busy during an individual request; other locations remain usable. Bulk actions wait until individual requests finish.

"Command sent" and "fresh status received" describe dispatch and heartbeat activity only. They do not confirm that a door opened, closed, or locked, or that a restart completed.

Individual results remain in each command cell until the next action or page reload.'])
        </div>
        <div class="tech-admin-command-count d-flex align-items-center gap-2">
            <span class="tech-admin-meta" id="tech-admin-target-count">Waiting for locations</span>
            @include('partials.admin_help_tooltip', ['text' => 'Open All Doors, Close All Doors and Restart All Devices target all active locations in this table:
• including offline or unknown devices
• excluding Additional Inventory, Default Menu and Delivery

One confirmation shows the action and current location count; the server resolves the targets when the request arrives.

All commands are sent before one shared status wait of up to 12 seconds. Requests are never retried automatically.'])
        </div>
        <button type="button" class="btn btn-sm btn-primary js-tech-bulk-command" data-command="open_door" data-label="Open All Doors" disabled>Open All Doors</button>
        <button type="button" class="btn btn-sm btn-primary js-tech-bulk-command" data-command="close_door" data-label="Close All Doors" disabled>Close All Doors</button>
        <button type="button" class="btn btn-sm btn-danger js-tech-bulk-command" data-command="restart_device" data-label="Restart All Devices" disabled>Restart All Devices</button>
    </div>
    {{-- Command feedback belongs in temporary top-right toasts rather than a
         permanent alert that pushes the large status table down. Each action
         creates its own toast, so a pending message and its result can stack. --}}
    <div id="tech-admin-toast-container" class="toast-container position-fixed top-0 end-0 p-3" style="z-index: 1090;" aria-live="polite" aria-atomic="true"></div>
    <div class="table-responsive">
        <table class="table table-bordered table-striped table-hover table-vcenter" id="techAdminTable">
            <thead>
                <tr>
                    <th>ID</th>
                    <th>Location</th>
                    <th>Store</th>
                    <th>Client ID</th>
                    <th>PI Status</th>
                    <th>App Status</th>
                    <th>Network</th>
                    <th>CPU Temp</th>
                    <th>Vending Temp</th>
                    <th>Download</th>
                    <th>Upload</th>
                    <th>Door Status</th>
                    <th>Online Since</th>
                    <th>Device Commands</th>
                </tr>
            </thead>
            <tbody>
                <tr>
                    <td colspan="14" class="text-center text-muted">Loading Pi status rows...</td>
                </tr>
            </tbody>
        </table>
    </div>
</div>
@else
{{-- Full-window screen that centres the sign-in card (see .tech-admin-login-screen).
     Card padding grows from 1rem on phones to 1.5rem from the "sm" width (576px) up. --}}
<div class="tech-admin-login-screen">
    <form class="tech-admin-login card shadow-sm" method="POST" action="{{ route('tech_admin.login', request()->query()) }}">
        <div class="card-body p-3 p-sm-4">
            @csrf
            <h1 class="h4 mb-1">Tech Admin</h1>
            <p class="text-body-secondary mb-3">Enter the Master Admin password to open Tech Admin.</p>
            <label for="tech-admin-password" class="form-label">Password</label>
            <input id="tech-admin-password" name="password" type="password" class="form-control" autocomplete="current-password" required autofocus @if($errors->has('password')) aria-invalid="true" aria-describedby="tech-admin-login-error" @endif>
            @error('password')<p id="tech-admin-login-error" class="text-danger mt-2 mb-0" role="alert">{{ $message }}</p>@enderror
            <button class="btn btn-primary w-100 mt-3" type="submit">Sign in</button>
        </div>
    </form>
</div>
@endif
@endsection

@section('scripts')
    @if (! $techAdminEmbedded)
        {{-- The plain Laravel layout does not load jQuery, while this existing
             page uses jQuery for polling and command requests. --}}
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js" integrity="sha512-v2CJ7UaYy4JwqLDIrZUI/4hqeoQieOmAZNXBeQyjo21dadnwR+8ZaIJVT8EE2iyI61OV8e6M8PP2/4hpQINQ/g==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    @endif
    @parent
    @include('partials.app_navigation')

    {{-- Only a signed-in page polls statuses and wires up the device buttons; the
         sign-in form needs none of this (the endpoints would answer 401 anyway). --}}
    @if($techAdminUnlocked)
    <script type="text/javascript">
        $(function () {
            const statusesUrl = @json(route('tech_admin.statuses'));
            const checkUrl = @json(route('tech_admin.check_pi'));
            const commandUrl = @json(route('tech_admin.command'));
            const commandAllUrl = @json(route('tech_admin.command_all'));
            const pollingIntervalMs = 15000;
            let isLoadingStatuses = false;
            let statusRows = [];
            let statusesReady = false;
            let isDispatching = false;
            // Polling rebuilds the table, so pending/result state must live outside
            // the DOM. Individual requests only lock their own location, allowing
            // other rows to work while a slow or offline Pi uses its response window.
            // The bulk flag still locks every row because it targets every device.
            const pendingLocations = new Set();
            const commandStates = new Map();
            // Column names read once from the table header (<th> texts, e.g. "PI Status").
            // renderRow() puts them on each cell as data-label for the phone card layout,
            // so the names live only in the header HTML and are never typed twice.
            const columnLabels = $('#techAdminTable thead th').map(function () {
                return $(this).text().trim();
            }).get();

            // Some browsers restore form controls on reload; every page load starts
            // with the complete location list, so reset the filter explicitly.
            $('#tech-admin-status-filter').val('all');

            // The shared admin sign-in can end while this page is open: it expires
            // after the session lifetime, someone pressed Logout, or the password
            // was changed. The server then answers 401 (sign-in required) or 419
            // (outdated security token) and did NOT run the request. Reloading
            // shows the password form again (or, if still signed in, a fresh token).
            // The embedded page always renders its shell, so reloading it would
            // just loop; it opens the plain sign-in page instead (only reachable
            // if the Shopify token is refused, which a real admin never sees).
            // Returns true when it navigated, so callers can skip their own error UI.
            function reloadWhenSignedOut(xhr) {
                if (xhr.status !== 401 && xhr.status !== 419) {
                    return false;
                }

                if (@json($techAdminEmbedded)) {
                    window.location.href = @json(route('tech_admin.index'));
                } else {
                    window.location.reload();
                }
                return true;
            }

            function escapeHtml(value) {
                return $('<div>').text(value ?? '').html();
            }

            function escapeHtmlAttribute(value) {
                return escapeHtml(value).replace(/"/g, '&quot;').replace(/'/g, '&#39;');
            }

            function renderStatusBadge(value) {
                const normalized = (value || 'unknown').toString().toLowerCase();
                const label = normalized.charAt(0).toUpperCase() + normalized.slice(1);

                return '<span class="tech-admin-status ' + escapeHtml(normalized) + '">' + escapeHtml(label) + '</span>';
            }

            function renderAppStatusCell(row) {
                const versionText = row.app_version ? '<div class="tech-admin-subtext">' + escapeHtml(row.app_version) + '</div>' : '';

                return renderStatusBadge(row.app_status) + versionText;
            }

            function formatMetric(value, unit) {
                if (value === null || value === undefined || value === '') {
                    return '-';
                }

                const text = String(value).trim();

                return /^-?\d+(\.\d+)?$/.test(text) ? text + ' ' + unit : text;
            }

            function renderRow(row, indexLabel) {
                const locationAttribute = escapeHtmlAttribute(row.location);
                const commandButtons = [
                    '<div class="tech-admin-actions">',
                        '<button type="button" class="btn btn-sm btn-outline-secondary js-tech-device-action js-tech-check-pi" data-label="Check PI Response" data-location="' + locationAttribute + '" title="Request a lightweight status response from this device">',
                            'Check PI Response',
                        '</button>',
                        '<button type="button" class="btn btn-sm btn-outline-primary js-tech-device-action js-tech-device-command" data-label="Test Internet" data-command="test_internet_connection" data-location="' + locationAttribute + '" title="Run one manual internet speed test on this device">',
                            'Test Internet',
                        '</button>',
                        '<button type="button" class="btn btn-sm btn-outline-danger js-tech-device-action js-tech-device-command" data-label="Restart Device" data-command="restart_device" data-location="' + locationAttribute + '" title="Restart this device">',
                            'Restart Device',
                        '</button>',
                        '<button type="button" class="btn btn-sm btn-outline-primary js-tech-device-action js-tech-device-command" data-label="Open Door" data-command="open_door" data-location="' + locationAttribute + '" title="Request this device to open the door">Open Door</button>',
                        '<button type="button" class="btn btn-sm btn-outline-primary js-tech-device-action js-tech-device-command" data-label="Close Door" data-command="close_door" data-location="' + locationAttribute + '" title="Request this device to close the door">Close Door</button>',
                    '</div>',
                    '<div class="tech-admin-command-result small mt-1" role="status">' + escapeHtml(commandStates.get(row.location) || '') + '</div>'
                ].join('');

                // Cell contents in the same order as the table header columns.
                const cells = [
                    escapeHtml(indexLabel || '-'),
                    escapeHtml(row.location || '-'),
                    escapeHtml(row.store || '-'),
                    escapeHtml(row.client_id || '-'),
                    renderStatusBadge(row.pi_status),
                    renderAppStatusCell(row),
                    escapeHtml(row.network_status || '-'),
                    escapeHtml(formatMetric(row.cpu_temp, 'C')),
                    escapeHtml(formatMetric(row.temperature, 'C')),
                    escapeHtml(formatMetric(row.download_mbps, 'Mbps')),
                    escapeHtml(formatMetric(row.upload_mbps, 'Mbps')),
                    escapeHtml(row.door_status || '-'),
                    escapeHtml(row.online_since || '-'),
                    commandButtons
                ];
                const lastCellIndex = cells.length - 1;

                // Each <td> gets data-label = its column's header text (e.g. "CPU Temp").
                // Laptops ignore it; on phones the CSS shows it in front of the value,
                // because the header row is hidden in the phone card layout.
                // The last cell (Device Commands) gets an extra class so its buttons
                // can sit under the label on phones.
                return '<tr data-location-slug="' + escapeHtml(row.location_slug || '') + '">'
                    + cells.map(function (cellHtml, index) {
                        const cellClass = index === lastCellIndex ? ' class="tech-admin-commands-cell"' : '';

                        return '<td data-label="' + escapeHtmlAttribute(columnLabels[index] || '') + '"' + cellClass + '>' + cellHtml + '</td>';
                    }).join('')
                    + '</tr>';
            }

            // The dropdown value, or 'all' for anything unexpected.
            function getSelectedPiStatusFilter() {
                const selectedFilter = ($('#tech-admin-status-filter').val() || 'all').toString().toLowerCase();

                return ['online', 'offline', 'offline_7_days', 'unknown'].includes(selectedFilter) ? selectedFilter : 'all';
            }

            // statusRows always keeps the COMPLETE server list; this only picks the
            // rows to display. "offline_7_days" trusts the server's long_offline flag
            // (offline and silent for more than 7 days) instead of re-doing date math
            // in the browser, so browser clocks and time zones cannot change it.
            function filterRowsByPiStatus(rows, selectedFilter) {
                if (selectedFilter === 'all') {
                    return rows;
                }

                return rows.filter(function (row) {
                    if (selectedFilter === 'offline_7_days') {
                        return row.long_offline === true;
                    }

                    return (row.pi_status || 'unknown').toString().toLowerCase() === selectedFilter;
                });
            }

            function emptyRowsMessage(selectedFilter) {
                // A typed location search that hides every row gets its own message,
                // so the admin knows the search (not the PI Status filter) emptied the table.
                if (window.adminLocationSearch.term() !== '') {
                    return 'No locations match your search.';
                }

                return {
                    online: 'No online locations found.',
                    offline: 'No offline locations found.',
                    offline_7_days: 'No locations offline for 7 or more days found.',
                    unknown: 'No locations with an unknown PI status found.'
                }[selectedFilter] || 'No active locations found.';
            }

            function renderRows(rows, selectedFilter) {
                if (!rows.length) {
                    return '<tr><td colspan="14" class="text-center text-muted">' + escapeHtml(emptyRowsMessage(selectedFilter)) + '</td></tr>';
                }

                return rows.map(function (row, index) {
                    return renderRow(row, (index + 1) + '.');
                }).join('');
            }

            function renderCurrentRows() {
                const selectedFilter = getSelectedPiStatusFilter();
                // Two filters, one after the other: first the PI Status dropdown, then the
                // "Search location" box (shared partial). statusRows itself is never changed,
                // so clearing either filter brings every row straight back.
                const visibleRows = filterRowsByPiStatus(statusRows, selectedFilter).filter(function (row) {
                    return window.adminLocationSearch.matches(row.location);
                });
                $('#techAdminTable tbody').html(renderRows(visibleRows, selectedFilter));
                // Newly rendered buttons must inherit the in-flight request lock.
                $('.js-tech-device-action').each(function () {
                    $(this).prop('disabled', isDispatching || pendingLocations.has($(this).data('location')));
                });
                $('.js-tech-bulk-command').prop('disabled', isDispatching || pendingLocations.size > 0 || !statusesReady || !statusRows.length);
                $('#tech-admin-target-count').text(statusRows.length + ' locations');
            }

            function replaceOrAppendRow(row) {
                if (!row || !row.location_slug) {
                    return false;
                }
                const index = statusRows.findIndex(function (existing) {
                    return existing.location_slug === row.location_slug;
                });
                if (index >= 0) {
                    statusRows[index] = row;
                } else {
                    statusRows.push(row);
                }
                return true;
            }

            function updateLastUpdatedLabel(isoValue) {
                if (!isoValue) {
                    return;
                }

                // The server sends a machine timestamp like "2026-12-02T10:00:00+01:00".
                // Show it as a normal date and time instead, e.g. "2 Dec 2026, 10:00:00",
                // in the viewer's own language and time zone (the timestamp carries
                // its UTC offset, so the moment shown is always correct).
                // If the browser cannot read the value, fall back to the raw text.
                const updatedAt = new Date(isoValue);
                const readableValue = isNaN(updatedAt.getTime())
                    ? isoValue
                    : updatedAt.toLocaleString(undefined, {
                        day: 'numeric',
                        month: 'short',
                        year: 'numeric',
                        hour: '2-digit',
                        minute: '2-digit',
                        second: '2-digit'
                    });

                $('#tech-admin-last-updated').text('Last update: ' + readableValue);
            }

            // Create a temporary Bootstrap toast for every command state. Both
            // Tech Admin layouts load Bootstrap's JavaScript, so this works in
            // Shopify embedded mode and when the page is opened directly.
            function showToast(message, type) {
                const container = document.getElementById('tech-admin-toast-container');

                if (!container || !window.bootstrap || !window.bootstrap.Toast) {
                    return;
                }

                const toastElement = document.createElement('div');
                toastElement.className = 'toast align-items-center text-bg-' + type + ' border-0';
                toastElement.setAttribute('role', 'alert');
                toastElement.setAttribute('aria-live', 'assertive');
                toastElement.setAttribute('aria-atomic', 'true');

                // Warning and info backgrounds use dark text, so their close
                // buttons must also use Bootstrap's dark default icon.
                const darkCloseButton = type === 'warning' || type === 'info';
                const closeButtonClass = darkCloseButton ? 'btn-close' : 'btn-close btn-close-white';

                toastElement.innerHTML =
                    '<div class="d-flex">' +
                        '<div class="toast-body"></div>' +
                        '<button type="button" class="' + closeButtonClass + ' me-2 m-auto" data-bs-dismiss="toast" aria-label="Close"></button>' +
                    '</div>';

                // textContent prevents a location or error message from being
                // interpreted as HTML inside the notification.
                toastElement.querySelector('.toast-body').textContent = message;
                container.appendChild(toastElement);

                const toast = new window.bootstrap.Toast(toastElement, {
                    autohide: true,
                    delay: 6000
                });

                toastElement.addEventListener('hidden.bs.toast', function () {
                    toastElement.remove();
                });

                toast.show();
            }

            function loadStatuses() {
                if (isLoadingStatuses) {
                    return;
                }

                isLoadingStatuses = true;

                $.ajax({
                    url: statusesUrl,
                    type: 'GET',
                    dataType: 'json',
                    success: function (response) {
                        statusRows = Array.isArray(response.data) ? response.data : [];
                        statusesReady = true;
                        renderCurrentRows();
                        updateLastUpdatedLabel(response.meta ? response.meta.generated_at : null);
                        initializeAdminHelpTooltips();
                    },
                    error: function (xhr) {
                        if (reloadWhenSignedOut(xhr)) {
                            return;
                        }
                        const errorMessage = window.getAjaxErrorMessage(xhr, 'Unable to load Pi status rows.');
                        // Keep command feedback and pending controls visible if a poll
                        // fails. A failed refresh must never unlock a running request.
                        statusesReady = false;
                        renderCurrentRows();
                        $('#tech-admin-last-updated').text(errorMessage);
                    },
                    complete: function () {
                        isLoadingStatuses = false;
                    }
                });
            }

            function recordCommandResult(data, actionLabel) {
                const detail = data.published
                    ? (data.pi_replied ? 'Command sent; fresh status received.' : 'Command sent; no fresh status received within ~12s.')
                    : 'Publish failed; delivery not confirmed.';
                commandStates.set(data.location, actionLabel + ': ' + detail);
                replaceOrAppendRow(data.latest_row || null);
            }

            function sendDeviceAction($button, url, requestData, actionLabel, pendingLabel) {
                const isBulk = url === commandAllUrl;
                if (isDispatching || (isBulk ? pendingLocations.size > 0 : pendingLocations.has(requestData.location))) {
                    return;
                }
                const targets = isBulk ? statusRows.map(row => row.location) : [requestData.location];
                if (isBulk) {
                    isDispatching = true;
                } else {
                    pendingLocations.add(requestData.location);
                }
                targets.forEach(location => commandStates.set(location, actionLabel + ': ' + pendingLabel));
                renderCurrentRows();
                showToast('Sending ' + actionLabel + (isBulk ? ' to ' + targets.length + ' locations...' : ' to ' + requestData.location + '...'), 'info');

                function handleResponse(response) {
                    const results = isBulk ? response.data : [response.data];
                    results.forEach(data => recordCommandResult(data, actionLabel));
                    updateLastUpdatedLabel(response.meta ? response.meta.generated_at : null);
                    if (isBulk) {
                        const meta = response.meta;
                        showToast(actionLabel + ': ' + meta.sent + '/' + meta.total + ' commands sent; ' + meta.failed + ' failed; fresh status received from ' + meta.responded + '.',
                            meta.sent === 0 ? 'danger' : (meta.failed || meta.responded < meta.sent ? 'warning' : 'success'));
                    } else {
                        const data = response.data;
                        showToast(requestData.location + ' — ' + commandStates.get(requestData.location),
                            !data.published ? 'danger' : (data.pi_replied ? 'success' : 'warning'));
                    }
                }

                $.ajax({
                    url: url,
                    type: 'POST',
                    dataType: 'json',
                    data: requestData,
                    success: handleResponse,
                    error: function (xhr) {
                        // 401/419 means the command was refused before any MQTT
                        // message was sent, so "delivery unknown" would be wrong.
                        if (reloadWhenSignedOut(xhr)) {
                            return;
                        }
                        const response = xhr.responseJSON;
                        // HTTP 500 can contain a complete set of failed publishes.
                        // Transport failures are uncertain: never claim nothing was
                        // sent, and never retry a door/restart command automatically.
                        if (response && (isBulk ? Array.isArray(response.data) : response.data && response.data.location)) {
                            handleResponse(response);
                            return;
                        }
                        const message = xhr.status === 422
                            ? window.getAjaxErrorMessage(xhr, 'Request rejected.')
                            : 'Delivery unknown. Check device status before sending again; this request was not retried.';
                        targets.forEach(location => commandStates.set(location, actionLabel + ': ' + message));
                        showToast(message, 'danger');
                    },
                    complete: function () {
                        // Finishing one row must not release another row's lock.
                        // Requests for different locations may complete in any order.
                        if (isBulk) {
                            isDispatching = false;
                        } else {
                            pendingLocations.delete(requestData.location);
                        }
                        renderCurrentRows();
                    }
                });
            }

            // Re-draw from the cached full list. Pending per-location locks and
            // command results live outside the DOM, so changing the filter while
            // a request runs is safe and never unlocks a busy row.
            $(document).on('change', '#tech-admin-status-filter', function () {
                renderCurrentRows();
            });

            // Same for every keystroke in the "Search location" box (and its Clear button,
            // which fires this same "input" event): re-draw from the cached list, no server call.
            $(document).on('input', '#admin-location-search', function () {
                renderCurrentRows();
            });

            $(document).on('click', '.js-tech-bulk-command', function () {
                if (isDispatching || pendingLocations.size > 0 || !statusesReady || !statusRows.length) {
                    return;
                }
                const $button = $(this);
                const actionLabel = $button.data('label');
                if (!window.confirm(actionLabel + ' for ' + statusRows.length + ' locations, including offline or unknown devices?')) {
                    return;
                }
                sendDeviceAction($button, commandAllUrl, {
                    _token: @json(csrf_token()),
                    command: $button.data('command')
                }, actionLabel, 'Sending command...');
            });

            $(document).on('click', '.js-tech-check-pi', function () {
                const $button = $(this);
                const location = $button.data('location');

                if (isDispatching || pendingLocations.has(location) || !location) {
                    return;
                }

                sendDeviceAction(
                    $button,
                    checkUrl,
                    {
                        _token: @json(csrf_token()),
                        location: location
                    },
                    'PI response check',
                    'Checking...'
                );
            });

            $(document).on('click', '.js-tech-device-command', function () {
                const $button = $(this);
                const location = $button.data('location');
                const command = $button.data('command');
                const commandLabel = {
                    restart_device: 'Restart command',
                    open_door: 'Open door command',
                    close_door: 'Close door command'
                }[command] || 'Internet test command';

                if (isDispatching || pendingLocations.has(location) || !location || !command) {
                    return;
                }

                if (command === 'restart_device' && !window.confirm('Restart the device at ' + location + '?')) {
                    return;
                }

                if (command === 'open_door' && !window.confirm('Open the door at ' + location + '?')) {
                    return;
                }

                // Closing uses the same confirmation and per-location lock as
                // opening; the Pi handler decides how the hardware responds.
                if (command === 'close_door' && !window.confirm('Close the door at ' + location + '?')) {
                    return;
                }

                sendDeviceAction(
                    $button,
                    commandUrl,
                    {
                        _token: @json(csrf_token()),
                        location: location,
                        command: command
                    },
                    commandLabel,
                    'Sending command...'
                );
            });

            window.waitForShopifySessionToken(function () {
                loadStatuses();
                window.setInterval(loadStatuses, pollingIntervalMs);
            });
        });
    </script>
    @endif
@endsection
