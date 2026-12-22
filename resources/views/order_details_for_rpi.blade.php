{{--
|--------------------------------------------------------------------------
| RPI Order Details View
|--------------------------------------------------------------------------
|
| Displays existing order-level fulfillment records saved by device ingestion.
| Follows the exact same conditional layout pattern as drivers.blade.php
| and kitchen.blade.php:
|   - ?menu=1 → renders inside Shopify admin shell (AppBridge layout)
|   - no menu → renders standalone with dark navbar (for direct/kiosk access)
|
| Uses jQuery DataTable for pagination, sorting, and search.
| Only the current table page refreshes every 60 seconds, preserving search and page.
| "View" in Image before / Image after loads the fridge's photo only when
| clicked (see OrderDetailsForRpiController::photoImage).
|
--}}

@extends(! request()->attributes->get('master_frame') && (int) request('menu') === 1 ? 'shopify-app::layouts.default' : 'layouts.app')


@section('styles')
    @parent
    @if(! request()->attributes->get('master_frame') && (int) request('menu') !== 1)
        {{-- The other two layouts already include the DataTables stylesheet. --}}
        <link rel="stylesheet" href="{{ asset('js/plugins/datatables/dataTables.bootstrap4.css') }}">
    @endif
    <style>
        /* Only the wide table scrolls horizontally. Controls stay at the page
           width, including on narrow phones and inside the Master Admin frame. */
        .rpi-order-details { min-width: 0; max-width: 100%; }
        .rpi-order-details .dataTables_wrapper { width: 100%; min-width: 0; }
        .rpi-order-details .rpi-table-controls { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; margin: .75rem 0; }
        .rpi-order-details .rpi-table-controls > div { max-width: 100%; }
        .rpi-order-details .dataTables_length label,
        .rpi-order-details .dataTables_filter label { display: flex; flex-wrap: wrap; align-items: center; gap: .35rem; margin: 0; white-space: normal; }
        .rpi-order-details .dataTables_filter input { width: 12rem; max-width: 100%; margin-left: 0; }
        .rpi-order-details .dataTables_wrapper .dataTables_info { white-space: normal; overflow-wrap: anywhere; }
        .rpi-order-details .dataTables_paginate .pagination { flex-wrap: wrap; justify-content: flex-start; }
        .rpi-order-details .page-link { min-width: 44px; min-height: 44px; display: inline-flex; align-items: center; justify-content: center; }
        .rpi-order-details .dataTables_processing { position: static; width: auto; height: auto; margin: .75rem 0; padding: .75rem; text-align: left; }
        .rpi-order-details .rpi-table-scroll { max-width: 100%; }
        /* COLUMN WIDTHS: "auto" layout = every column is only as wide as its
           content needs (a short order number gets a narrow column, a long
           location name a wider one) instead of six equal columns. The table
           still spans the page width. When the screen is narrower than the
           content (phones), the table scrolls sideways inside its own box
           (.rpi-table-scroll above); the page itself never scrolls sideways. */
        .rpi-order-details table { width: 100% !important; table-layout: auto; }
        /* CELLS: every value stays on ONE line (td nowrap), so each row is one
           compact line and a long location name never makes its row taller.
           Only the header text (th) may wrap onto 2-3 lines when space is
           short. A row grows only for several "View" links, listed under each
           other. Everything starts at the top of its cell, next to the sort
           arrows (↑↓), which DataTables' compact style draws at the top too. */
        .rpi-order-details th { white-space: normal; vertical-align: top; }
        .rpi-order-details td { white-space: nowrap; vertical-align: top; }
        /* HEADER PADDING in the compact table: DataTables' compact style keeps
           only 20px on the right of every header, slightly less than its two
           sort arrows need, so "↑" could touch the text of a narrow column
           (e.g. "Order"). Sortable headers get 1.75rem (28px) instead; the two
           image headers have no arrows, so they keep the normal small padding. */
        .rpi-order-details table.dataTable.table-sm > thead > tr > th { padding-right: 1.75rem; }
        .rpi-order-details table.dataTable.table-sm > thead > tr > th.sorting_disabled { padding-right: .25rem; }
        /* ALIGNMENT: these classes are given to the columns in the DataTables
           "columns" list in the script below (header + body cells):
           - rpi-col-order = order numbers right-aligned (like numbers in a sheet);
           - rpi-col-date  = scheduled pickup date and QR scan time centered.
           Location and the two image columns stay left-aligned. */
        .rpi-order-details .rpi-col-order { text-align: right; }
        .rpi-order-details .rpi-col-date { text-align: center; }
        /* PINNED ORDER COLUMN: when the table scrolls sideways (phones), the
           Order column stays on the left, so every row still shows its order
           number. Table cells have a solid background, so the other columns
           slide underneath it. "table.dataTable" makes this rule stronger than
           DataTables' own "position: relative" on the sortable header cells. */
        .rpi-order-details table.dataTable .rpi-col-order { position: sticky; left: 0; z-index: 1; }
        /* Several images = a bulleted list of "View 1", "View 2"... links,
           one per line, with no extra gap between the lines. */
        .rpi-order-details .rpi-value-list { padding-left: 1.1rem; margin-bottom: 0; }
        .rpi-order-details .admin-help-row { flex-wrap: wrap; }
        .rpi-order-details .admin-help-tooltip:focus-visible { outline: 2px solid #0d6efd; outline-offset: 3px; }
        /* "View" image links: a link-style button exactly one text line tall
           (24px = the minimum comfortable tap size), without the usual button
           padding and border, so it lines up with the text in the other cells.
           "View 1" never splits over two lines. */
        .rpi-order-details .rpi-image-reference { min-height: 24px; padding: 0; border: 0; vertical-align: baseline; text-align: left; white-space: nowrap; }
        .rpi-order-details .rpi-image-dialog { width: min(56rem, calc(100vw - 2rem)); max-width: calc(100vw - 2rem); max-height: calc(100vh - 2rem); max-height: calc(100dvh - 2rem); padding: 1rem; border: 1px solid #6c757d; border-radius: .5rem; overflow: auto; }
        .rpi-order-details .rpi-image-dialog::backdrop { background: rgba(0, 0, 0, .65); }
        /* Popup top bar: title on the left, buttons on the right. "wrap" lets
           the buttons move under the title on a narrow phone instead of
           squeezing it. */
        .rpi-order-details .rpi-image-dialog-header { display: flex; flex-wrap: wrap; align-items: center; justify-content: space-between; gap: .75rem; margin-bottom: 1rem; }
        .rpi-order-details .rpi-image-dialog-actions { display: flex; gap: .5rem; margin-left: auto; }
        .rpi-order-details .rpi-image-dialog-header h2 { font-size: 1.25rem; margin: 0; }
        .rpi-order-details .rpi-image-dialog-close { min-width: 44px; min-height: 44px; }
        /* "Open original size" link-button, next to Close: same look and the
           same comfortable tap size. */
        .rpi-order-details .rpi-image-original { min-height: 44px; display: inline-flex; align-items: center; }
        .rpi-order-details .rpi-image-dialog img { max-width: 100%; max-height: 65vh; object-fit: contain; }
        .rpi-order-details .rpi-image-caption { overflow-wrap: anywhere; }
    </style>
@endsection

@section('content')

{{-- === SHOPIFY ADMIN MODE (menu=1) === --}}
{{-- Show AppBridge navigation and page heading with action buttons --}}
@if(! request()->attributes->get('master_frame') && (int) request('menu') === 1)
@include('partials.app_nav')

<s-page heading="RPI Order Details">
    @include('partials.app_page_actions', ['primaryAction' => ['label' => 'Location Products', 'path' => '/location_products']])
</s-page>
@endif

{{-- === STANDALONE MODE (no menu param) === --}}
{{-- Show a simple dark navbar with logo and title, for kiosk/direct access --}}
@if(! request()->attributes->get('master_frame') && (int) request('menu') !== 1)
<nav class="navbar row navbar-dark bg-dark" style="margin-top: -25px;">
    <div class="container-fluid">
        <!-- Logo on the left -->
        <a class="navbar-brand" href="#">
            <img src="{{ asset('logo.png') }}" alt="Logo" height="40" class="d-inline-block align-text-top">
        </a>

        <!-- Title in the center -->
        <div class="mx-auto">
            <h5 class="navbar-text text-white mb-0">{{ $title }}</h5>
        </div>

        <!-- Empty div for balance -->
        <div></div>
    </div>
</nav>
<br>
@endif


{{-- Fetch one page of fulfillments (one row per picked-up order). The table
     shows only what the client asked for, in this order: Order, Location,
     Scheduled pickup date, Timestamp QR code scan, Image before, Image after.
     $scanTimezone is the business timezone the QR scan times are shown in
     (the same setting the Pi order sync uses), so the notes name it exactly. --}}
@php($scanTimezone = config('mqtt-client.order_sync.timezone', 'Europe/Berlin'))
<div class="container-fluid p-2 rpi-order-details">
    <div class="admin-help-row">
        <span class="fw-semibold">Order fulfillment details</span>
        @include('partials.admin_help_tooltip', ['text' => 'Each row is one order picked up at a fridge. After the customer scans the order\'s QR code, the fridge (Raspberry Pi) reports the pickup to the server and the row appears here.'])
    </div>
    <div class="admin-help-row">
        <span class="fw-semibold">RPI details table</span>
        @include('partials.admin_help_tooltip', ['text' => 'Search by order number, location or scheduled pickup date. The table starts with the latest scheduled pickup date, then the highest order number, and refreshes every 60 seconds while keeping your search and page. Order numbers open the order in Shopify in a new tab. Click View to load the before or after photo from the fridges\' photo storage and show it here on the page; this can take a few seconds. If the fridge saved no photo for that order, the popup says so. In the popup, Open original size opens the full-size camera photo in a new tab.'])
    </div>
    <p id="rpi-data-notes" class="small text-muted mb-2">QR code scan times are shown in {{ $scanTimezone }} time. Click View to load a photo here on the page (this can take a few seconds).</p>
    <div id="rpi-load-error" class="alert alert-warning" role="alert" hidden>
        <span>Unable to load fulfillment records. Please retry.</span>
        <button id="rpi-retry" type="button" class="btn btn-outline-dark btn-sm ms-2">Retry</button>
    </div>
    <div id="rpi-table-region" aria-busy="false">
        {{-- "table-sm" = Bootstrap 5's compact table (small cell padding). It
             replaces "table-condensed", the old Bootstrap 3 name that does
             nothing in the Bootstrap 5 these pages load. --}}
        <table id="rpi-fulfillments" aria-label="Order fulfillment details" aria-describedby="rpi-data-notes" class="table table-bordered table-striped table-hover table-vcenter table-sm js-dataTable-full">
            <thead>
                {{-- Column order = the client's list. The JS "columns" setting
                     below must keep exactly the same order. --}}
                <tr>
                    <th scope="col">Order</th>
                    <th scope="col">Location</th>
                    <th scope="col">Scheduled pickup date</th>
                    <th scope="col">Timestamp QR code scan
                        @include('partials.admin_help_tooltip', ['text' => 'When the fridge reported this order\'s QR code scan to the server, in '.$scanTimezone.' time. The fridge reports it right after the scan and pickup, so it is normally only seconds after the real scan.'])
                    </th>
                    <th scope="col">Image before</th>
                    <th scope="col">Image after</th>
                </tr>
            </thead>
            <tbody></tbody>
        </table>
    </div>
    {{-- Native dialog supplies modal focus handling and Escape-to-close. There
         is deliberately no image src until the admin clicks a reference. --}}
    <dialog id="rpi-image-dialog" class="rpi-image-dialog" aria-labelledby="rpi-image-title" aria-describedby="rpi-image-caption">
        <div class="rpi-image-dialog-header">
            <h2 id="rpi-image-title">Image preview</h2>
            {{-- Top-right buttons. "Open original size" is shown once a fridge
                 photo has loaded: it opens the full-size camera photo (about
                 2.5 MB) in a new tab, where it can be zoomed. --}}
            <div class="rpi-image-dialog-actions">
                <a id="rpi-image-original" class="btn btn-outline-secondary rpi-image-original" target="_blank" rel="noopener" aria-label="Open the original size photo in a new tab" hidden>Open original size</a>
                <button id="rpi-image-close" type="button" class="btn btn-outline-secondary rpi-image-dialog-close" autofocus>Close</button>
            </div>
        </div>
        <p id="rpi-image-status" role="status" aria-live="polite"></p>
        <div class="text-center">
            <img id="rpi-image-preview" alt="Reported image preview" referrerpolicy="no-referrer" hidden>
        </div>
        <p id="rpi-image-caption" class="rpi-image-caption small mt-3 mb-0"></p>
    </dialog>
</div>

@endsection

@section('scripts')
    @parent
    @if(request()->attributes->get('master_frame') || (int) request('menu') !== 1)
        {{-- The standalone layout has no DataTables bundle. Both direct access
             and Master Admin reuse the same assets as the Shopify layout. --}}
        <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js" integrity="sha512-v2CJ7UaYy4JwqLDIrZUI/4hqeoQieOmAZNXBeQyjo21dadnwR+8ZaIJVT8EE2iyI61OV8e6M8PP2/4hpQINQ/g==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
        <script src="{{ asset('js/plugins/datatables/jquery.dataTables.min.js') }}"></script>
        <script src="{{ asset('js/plugins/datatables/dataTables.bootstrap4.min.js') }}"></script>
    @endif
    @include('partials.app_navigation')

    <script type="text/javascript">
        $(function () {
            const errorNotice = document.getElementById('rpi-load-error');
            const tableRegion = document.getElementById('rpi-table-region');
            const imageDialog = document.getElementById('rpi-image-dialog');
            const imageTitle = document.getElementById('rpi-image-title');
            const imageCaption = document.getElementById('rpi-image-caption');
            const imageStatus = document.getElementById('rpi-image-status');
            const imagePreview = document.getElementById('rpi-image-preview');
            const imageClose = document.getElementById('rpi-image-close');
            const imageOriginal = document.getElementById('rpi-image-original');
            // Browser-memory address of the fridge photo on show (freed on close).
            let imageObjectUrl = null;
            let activeRequest = null;
            let requestSequence = 0;
            let imageSequence = 0;
            let imageTrigger = null;

            // Insert device values as text, never as markup.
            // Explicit empty checks preserve valid values such as numeric zero.
            function renderScalar(value, type) {
                const text = value === null || value === undefined || value === '' ? '' : String(value);
                if (type !== 'display') {
                    return text;
                }
                const element = document.createElement('span');
                element.textContent = text;
                return element.outerHTML;
            }

            // Accept an explicit web URL only. A filename is not enough to know
            // its storage location; never guess a URL or accept executable schemes.
            function webUrl(value) {
                if (typeof value !== 'string' || !/^https?:\/\//i.test(value) || /[\\\u0000-\u0020]/.test(value)) {
                    return null;
                }
                try {
                    const url = new URL(value);
                    return ['http:', 'https:'].includes(url.protocol) && !url.username && !url.password ? url.href : null;
                } catch (error) {
                    return null;
                }
            }

            // The server resolves storage references using Laravel's public disk.
            // Only resolve its single-slash paths against this origin; do not
            // invent a storage directory or turn raw filenames into requests.
            function previewUrl(value) {
                if (typeof value !== 'string' || /[\\\u0000-\u0020]/.test(value)) {
                    return null;
                }
                if (value.startsWith('/') && !value.startsWith('//')) {
                    try {
                        const url = new URL(value, window.location.origin);
                        return url.origin === window.location.origin ? url.href : null;
                    } catch (error) {
                        return null;
                    }
                }
                return webUrl(value);
            }

            function renderOrder(value, type, row) {
                const url = webUrl(row.shopify_order_url);
                if (type !== 'display' || !url || value === null || value === undefined || value === '') {
                    return renderScalar(value, type);
                }
                const link = document.createElement('a');
                link.href = url;
                link.target = '_blank';
                link.rel = 'noopener noreferrer';
                link.textContent = String(value);
                link.setAttribute('aria-label', 'Order ' + String(value) + ' (opens Shopify in a new tab)');
                return link.outerHTML;
            }

            // One "View" link-button with the settings every image link shares
            // (look, accessible name, popup title data). The caller adds what
            // the click needs: a stored file (older records) or the stage and
            // location to look the photo up in the fridges' photo storage.
            function imageButton(text, imageLabel, ariaSuffix, orderNumber) {
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'btn btn-link rpi-image-reference';
                button.textContent = text;
                button.setAttribute('aria-label', 'View ' + imageLabel.toLowerCase() + ' image' + ariaSuffix);
                button.dataset.imageLabel = imageLabel;
                button.dataset.orderNumber = orderNumber === null || orderNumber === undefined ? '' : String(orderNumber);
                button.setAttribute('aria-haspopup', 'dialog');
                return button;
            }

            // imageLabel ("Before"/"After") turns the list into image links;
            // orderNumber titles the popup ("... order 97657") and, together
            // with location, finds the photo in the fridges' photo storage.
            function renderList(values, type, imageLabel, imageUrls, orderNumber, location) {
                if (!Array.isArray(values) || values.length === 0) {
                    if (typeof imageLabel === 'string' && type === 'display') {
                        // No stored file name (every current fridge): the photo,
                        // if there is one, is in the fridges' photo storage.
                        // "View" asks the server for it only when clicked.
                        // Stage "pre" = before the pickup, "post" = after it.
                        if (orderNumber !== null && orderNumber !== undefined && orderNumber !== '' && typeof location === 'string' && location !== '') {
                            const button = imageButton('View', imageLabel, '', orderNumber);
                            button.dataset.photoStage = imageLabel === 'Before' ? 'pre' : 'post';
                            button.dataset.location = location;
                            return button.outerHTML;
                        }
                        const noImage = document.createElement('span');
                        noImage.className = 'text-muted';
                        noImage.textContent = 'No image';
                        return noImage.outerHTML;
                    }
                    return renderScalar(null, type);
                }
                if (type !== 'display') {
                    return values.join(' ');
                }
                const list = document.createElement('ul');
                // A single entry needs no bullet; several entries keep the list look.
                list.className = values.length > 1 ? 'rpi-value-list' : 'list-unstyled mb-0';
                values.forEach(function (value, index) {
                    const item = document.createElement('li');
                    if (typeof imageLabel === 'string') {
                        // Older records (2024) store each photo's file name. Keep
                        // it as button data, not image src, so nothing downloads
                        // until the admin clicks "View" (numbered when the fridge
                        // sent several, one per opening). The file name is shown
                        // as the caption inside the popup.
                        const number = values.length > 1 ? ' ' + (index + 1) : '';
                        const button = imageButton('View' + number, imageLabel, number, orderNumber);
                        button.dataset.imageReference = String(value);
                        // URL positions map to references within this one field.
                        // Before/after lists remain independent, not paired events.
                        button.dataset.imageUrl = Array.isArray(imageUrls) ? (previewUrl(imageUrls[index]) || '') : '';
                        item.appendChild(button);
                    } else {
                        item.textContent = String(value);
                    }
                    list.appendChild(item);
                });
                return list.outerHTML;
            }

            function resetImagePreview() {
                // Invalidate an earlier load before removing its source. A slow
                // response must not update a closed dialog or a newer preview.
                imageSequence++;
                imagePreview.onload = null;
                imagePreview.onerror = null;
                imagePreview.removeAttribute('src');
                imagePreview.hidden = true;
                // Free the memory of the previous fridge photo and hide its
                // "Open original size" button until a new photo has loaded.
                if (imageObjectUrl) {
                    URL.revokeObjectURL(imageObjectUrl);
                    imageObjectUrl = null;
                }
                imageOriginal.hidden = true;
                imageOriginal.removeAttribute('href');
                imageStatus.hidden = false;
                imageStatus.textContent = '';
                imageDialog.setAttribute('aria-busy', 'false');
            }

            // Shows one image in the open popup from its web address. "sequence"
            // is the click this load belongs to: a late answer for an earlier
            // click (or a closed popup) is ignored. "errorText" (optional)
            // replaces the default message when the image fails to load.
            function showImage(url, sequence, errorText) {
                imageStatus.textContent = 'Loading image…';
                imageDialog.setAttribute('aria-busy', 'true');
                imagePreview.onload = function () {
                    if (sequence === imageSequence && imageDialog.open) {
                        imagePreview.hidden = false;
                        imageStatus.hidden = true;
                        imageDialog.setAttribute('aria-busy', 'false');
                    }
                };
                imagePreview.onerror = function () {
                    if (sequence === imageSequence && imageDialog.open) {
                        imageStatus.textContent = errorText || 'Unable to load this image. The reference may be unavailable.';
                        imageDialog.setAttribute('aria-busy', 'false');
                    }
                };
                // Loading starts only after the click and validation. Do not
                // disclose the admin page URL to the image host as a referrer.
                imagePreview.referrerPolicy = 'no-referrer';
                imagePreview.src = url;
            }

            // Current fridges: asks this page's own address (same access checks
            // as the table) for the photo. The server finds it in the fridges'
            // photo storage and sends the photo itself as a smaller copy that
            // opens quickly; the browser never has to reach the storage.
            // 404 = no photo was saved for this order.
            function loadStoredPhoto(button, sequence) {
                // Shown when the lookup OR the photo download fails (e.g. a
                // dropped connection). The photo itself is fine: a new View
                // click asks for it again, so trying again usually works.
                const retryText = 'Could not load the photo right now. Please close this and click View again.';
                const address = new URL(window.location.href);
                address.hash = '';
                address.searchParams.set('photo_stage', button.dataset.photoStage);
                address.searchParams.set('photo_order', button.dataset.orderNumber);
                address.searchParams.set('photo_location', button.dataset.location);
                imageStatus.textContent = 'Loading photo… this can take a few seconds.';
                imageDialog.setAttribute('aria-busy', 'true');
                // The browser may reuse an answer for 10 minutes (the server
                // allows it), so reopening the same photo is instant.
                fetch(address.href, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                    credentials: 'same-origin'
                }).then(function (response) {
                    if (response.status === 404) {
                        return null;
                    }
                    if (!response.ok) {
                        throw new Error('Photo request failed: ' + response.status);
                    }
                    // X-Photo-Taken = the photo time from its name (fridge clock).
                    return response.blob().then(function (photo) {
                        return { photo: photo, taken: response.headers.get('X-Photo-Taken') || '' };
                    });
                }).then(function (result) {
                    if (sequence !== imageSequence || !imageDialog.open) {
                        return;
                    }
                    if (!result) {
                        imageStatus.textContent = 'No photo available for this order.';
                        imageDialog.setAttribute('aria-busy', 'false');
                        return;
                    }
                    if (result.photo.type.indexOf('image/') !== 0) {
                        throw new Error('The answer is not an image.');
                    }
                    // Caption: which order, fridge, stage and moment this photo
                    // is, so it is clear it belongs to the order in the title.
                    imageCaption.textContent = 'Order ' + button.dataset.orderNumber + ' · ' + button.dataset.location
                        + ' · ' + (button.dataset.photoStage === 'pre' ? 'before' : 'after') + ' pickup'
                        + (result.taken ? ' · photo taken ' + result.taken : '');
                    // "Open original size": the same address plus
                    // photo_original=1 sends the untouched camera photo,
                    // opened in a new tab where it can be zoomed.
                    const original = new URL(address.href);
                    original.searchParams.set('photo_original', '1');
                    imageOriginal.href = original.href;
                    imageOriginal.hidden = false;
                    // The received photo is shown from browser memory.
                    imageObjectUrl = URL.createObjectURL(result.photo);
                    showImage(imageObjectUrl, sequence, retryText);
                }).catch(function () {
                    // Never show server text; a fixed, clear message instead.
                    if (sequence === imageSequence && imageDialog.open) {
                        imageStatus.textContent = retryText;
                        imageDialog.setAttribute('aria-busy', 'false');
                    }
                });
            }

            tableRegion.addEventListener('click', function (event) {
                const button = event.target.closest('.rpi-image-reference');
                if (!button) {
                    return;
                }
                resetImagePreview();
                imageTrigger = button;
                // Popup title names the column and the order, e.g.
                // "Image before – order 97657", so it is clear which photo is open.
                imageTitle.textContent = 'Image ' + button.dataset.imageLabel.toLowerCase()
                    + (button.dataset.orderNumber ? ' – order ' + button.dataset.orderNumber : '');
                // Older records show their stored file name as the caption; for
                // current fridges the server's answer fills in the photo's name.
                imageCaption.textContent = button.dataset.imageReference || '';
                imageDialog.showModal();
                imageClose.focus();
                const sequence = imageSequence;

                if (button.dataset.photoStage) {
                    loadStoredPhoto(button, sequence);
                    return;
                }
                const url = previewUrl(button.dataset.imageUrl);
                if (!url) {
                    imageStatus.textContent = 'Preview unavailable: this reference is not a supported public image path or URL.';
                    return;
                }
                showImage(url, sequence);
            });

            imageClose.addEventListener('click', function () {
                imageDialog.close();
            });
            imageDialog.addEventListener('click', function (event) {
                const bounds = imageDialog.getBoundingClientRect();
                if (event.target === imageDialog && (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom)) {
                    imageDialog.close();
                }
            });
            imageDialog.addEventListener('close', function () {
                resetImagePreview();
                // A refresh already in flight may have replaced the original row.
                // In that case, return focus to the table search instead.
                const focusTarget = imageTrigger && imageTrigger.isConnected ? imageTrigger : document.querySelector('#rpi-fulfillments_filter input');
                if (focusTarget) {
                    focusTarget.focus();
                }
                imageTrigger = null;
            });

            const table = jQuery('#rpi-fulfillments').DataTable({
                serverSide: true,
                processing: true,
                autoWidth: false,
                searchDelay: 350,
                pageLength: 10,
                lengthMenu: [[5, 10, 20, 50], [5, 10, 20, 50]],
                // Newest scheduled pickup date first, then highest order number
                // (column 2 = Scheduled pickup date, column 0 = Order).
                order: [[2, 'desc'], [0, 'desc']],
                orderMulti: false,
                dom: '<"rpi-table-controls"lf>r<"table-responsive rpi-table-scroll"t><"rpi-table-controls"ip>',
                language: {
                    processing: '<span role="status" aria-live="polite">Loading fulfillment records…</span>',
                    emptyTable: 'No fulfillment records to display.',
                    zeroRecords: 'No matching fulfillment records.'
                },
                // Same order as the <th> headers above. The column positions
                // (0-5) are also what the server's sort map expects.
                // className = CSS classes DataTables puts on that column's header
                // AND body cells (styled in the <style> block at the top):
                // rpi-col-order = right-aligned and pinned left on phones,
                // rpi-col-date = centered. Location and images stay left-aligned.
                columns: [
                    { data: 'order_number', render: renderOrder, className: 'rpi-col-order' },
                    { data: 'location', render: renderScalar },
                    { data: 'scheduled_pickup_date', render: renderScalar, className: 'rpi-col-date' },
                    { data: 'qr_code_scanned_at', render: renderScalar, className: 'rpi-col-date' },
                    { data: 'before_images', render: function (values, type, row) { return renderList(values, type, 'Before', row.before_image_urls, row.order_number, row.location); }, orderable: false },
                    { data: 'after_images', render: function (values, type, row) { return renderList(values, type, 'After', row.after_image_urls, row.order_number, row.location); }, orderable: false }
                ],
                ajax: function (parameters, callback) {
                    const sequence = ++requestSequence;
                    // A newer search or page supersedes a slower previous request.
                    // Ignore its result so stale errors cannot replace current data.
                    if (activeRequest) {
                        activeRequest.abort();
                    }
                    errorNotice.hidden = true;
                    tableRegion.setAttribute('aria-busy', 'true');
                    activeRequest = jQuery.ajax({
                        // Keep UUID and all page flags, especially master_frame,
                        // so refreshes receive the same access checks as the page.
                        url: window.location.pathname + window.location.search,
                        type: 'GET',
                        dataType: 'json',
                        data: parameters
                    }).done(function (response) {
                        if (sequence === requestSequence) {
                            callback(response);
                        }
                    }).fail(function () {
                        if (sequence !== requestSequence) {
                            return;
                        }
                        // Finish DataTables' loading state without an alert popup.
                        // Never display server response text, which may be sensitive.
                        callback({ draw: parameters.draw, recordsTotal: 0, recordsFiltered: 0, data: [] });
                        errorNotice.hidden = false;
                    }).always(function () {
                        if (sequence === requestSequence) {
                            activeRequest = null;
                            tableRegion.setAttribute('aria-busy', 'false');
                        }
                    });
                }
            });

            document.getElementById('rpi-retry').addEventListener('click', function () {
                table.ajax.reload(null, false);
            });

            // Refresh rows only: false preserves the current page and search.
            const refreshTimer = window.setInterval(function () {
                if (!activeRequest && !imageDialog.open) {
                    table.ajax.reload(null, false);
                }
            }, 60000);
            window.addEventListener('pagehide', function () {
                window.clearInterval(refreshTimer);
            });
        });
    </script>
@endsection
