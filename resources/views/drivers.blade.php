@extends(! request()->attributes->get('master_frame') && (int) request('menu') === 1 ? 'shopify-app::layouts.default' : 'layouts.app')

@section('styles')
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/fontawesome.min.css" integrity="sha512-v8QQ0YQ3H4K6Ic3PJkym91KoeNT5S3PnDKvqnwqFD1oiqIl653crGZplPdU5KKtHjO0QKcQ2aUlQZYjHczkmGw==" crossorigin="anonymous" referrerpolicy="no-referrer" />
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.7.2/css/solid.min.css" integrity="sha512-DzC7h7+bDlpXPDQsX/0fShhf1dLxXlHuhPBkBo/5wJWRoTU6YL7moeiNoej6q3wh5ti78C57Tu1JwTNlcgHSjg==" crossorigin="anonymous" referrerpolicy="no-referrer" />
<style>
    /* Background colors for locations */
    .location-1 {
        background-color: #add8e6 !important; /* Light Blue */
    }
    .location-2 {
        background-color: #f5deb3 !important; /* Wheat */
    }
    .location-3 {
        background-color: #90ee90 !important; /* Light Green */
    }
    .location-4 {
        background-color: #dda0dd !important; /* Plum */
    }
    .location-5 { background-color: #ffe4b5 !important; /* Moccasin */ }
    .location-6 { background-color: #e6e6fa !important; /* Lavender */ }
    .location-7 { background-color: #d3d3d3 !important; /* Light Gray */ }
    .location-8 { background-color: #98fb98 !important; /* Pale Green */ }
    .location-9 { background-color: #afeeee !important; /* Pale Turquoise */ }
    .location-10 { background-color: #deb887 !important; /* Burlywood */ }
    .location-11 { background-color: #ffdead !important; /* Navajo White */ }
    .location-12 { background-color: #b0e0e6 !important; /* Powder Blue */ }
    .bg-success-subtle {
        background-color: #32cd32 !important; /* Changed to lime green */
    }
    button::after {
        position: absolute;
        z-index: 100;
        right: 16px;
    }
    .map_canvas {
        display: none;
    }
    /* Camera styles */
    #camera-container {
        position: relative;
        overflow: hidden;
        max-height: 60vh;
        margin-bottom: 10px;
    }
    .camera-overlay {
        position: absolute;
        top: 50%;
        left: 50%;
        transform: translate(-50%, -50%);
        font-size: 3rem;
        color: rgba(255,255,255,0.3);
        pointer-events: none;
        display: flex;
        align-items: center;
        justify-content: center;
        width: 100px;
        height: 100px;
        border-radius: 50%;
        border: 3px solid rgba(255,255,255,0.3);
        opacity: 0;
        transition: opacity 0.3s;
    }
    #camera-container:hover .camera-overlay {
        opacity: 1;
    }
    #camera-preview {
        width: 100%;
        max-width: 100%;
        height: auto;
        /* Inherit the container's max-height (60vh, 50/55vh on phones) so the WHOLE
           camera frame stays visible instead of the bottom being clipped off. The
           picture is scaled down to fit, which is exactly what gets captured. */
        max-height: inherit;
        margin: 0 auto;
        display: block;
        object-fit: contain;
    }
    #captured-image {
        width: 100%;
        max-width: 100%;
        height: auto;
        /* Same as the live preview: keep the entire captured still inside the box. */
        max-height: inherit;
        margin: 0 auto;
        display: none;
        object-fit: contain;
    }
    /* On-screen camera guide: a bright border + 3x3 grid laid over the live preview so
       drivers frame every fridge photo the same way. It is screen-only (never baked into
       the saved image) and purely visual, so pointer-events are off. JS positions it over
       the real picture area; these rules give it its look. */
    #camera-guide {
        position: absolute;        /* placed relative to #camera-container */
        display: none;             /* hidden until JS lays it over the live video */
        pointer-events: none;      /* never blocks the capture/upload buttons */
        z-index: 5;                /* above the video, below the controls (z-index 100) */
        border: 3px solid #ffc107; /* bright amber frame = the area to fill with boxes */
        /* A huge spread shadow paints everything OUTSIDE the guide a dim grey. The
           container's overflow:hidden clips this 9999px shadow to the visible box. */
        box-shadow: 0 0 0 9999px rgba(0, 0, 0, 0.35);
        /* Two linear-gradients draw the rule-of-thirds lines with no child elements:
           the first makes the two vertical lines, the second the two horizontal lines,
           each a thin amber stripe at 1/3 and 2/3 of the guide. */
        background-image:
            linear-gradient(to right,
                transparent calc(33.333% - 1px), rgba(255, 193, 7, 0.6) calc(33.333% - 1px),
                rgba(255, 193, 7, 0.6) calc(33.333% + 1px), transparent calc(33.333% + 1px),
                transparent calc(66.666% - 1px), rgba(255, 193, 7, 0.6) calc(66.666% - 1px),
                rgba(255, 193, 7, 0.6) calc(66.666% + 1px), transparent calc(66.666% + 1px)),
            linear-gradient(to bottom,
                transparent calc(33.333% - 1px), rgba(255, 193, 7, 0.6) calc(33.333% - 1px),
                rgba(255, 193, 7, 0.6) calc(33.333% + 1px), transparent calc(33.333% + 1px),
                transparent calc(66.666% - 1px), rgba(255, 193, 7, 0.6) calc(66.666% - 1px),
                rgba(255, 193, 7, 0.6) calc(66.666% + 1px), transparent calc(66.666% + 1px));
    }
    .camera-controls {
        margin-top: 15px;
        text-align: center;
        position: relative;
        z-index: 100;
    }
            /* Larger capture buttons for mobile */
        @media (max-width: 768px) {
            #camera-container {
                max-height: 50vh; /* Reduced height to ensure buttons are visible */
            }
            #capture-btn, #retake-btn, #upload-btn {
                font-size: 1.5rem;
                padding: 12px 20px;
                border-radius: 50%;
                width: 70px;
                height: 70px;
                display: flex;
                align-items: center;
                justify-content: center;
                margin: 0 auto 10px auto;
                box-shadow: 0 3px 8px rgba(0,0,0,0.3);
                position: relative;
                bottom: 0;
            }
        #capture-btn {
            background-color: #dc3545;
            border-color: #dc3545;
        }
        #capture-btn:active {
            transform: scale(0.95);
            box-shadow: 0 2px 5px rgba(0,0,0,0.3);
        }
                    #capture-btn i, #retake-btn i, #upload-btn i {
                font-size: 2rem;
            }
        .camera-controls {
            position: relative;
            margin-top: 10px;
            bottom: auto;
            left: auto;
            right: auto;
            display: flex;
            justify-content: center;
            align-items: center;
            flex-wrap: wrap;
        }
        .modal-dialog-camera {
            display: flex;
            align-items: center;
            min-height: calc(100% - 1rem);
            margin: 0.5rem auto;
        }
        .modal-content {
            display: flex;
            flex-direction: column;
            max-height: 95vh;
        }
        .modal-body {
            overflow-y: auto;
            padding: 1rem;
            display: flex;
            flex-direction: column;
            flex: 1 1 auto;
        }
        .modal-footer {
            padding: 0.75rem;
            border-top: 1px solid #dee2e6;
        }
    }
    .camera-resolution {
        display: none; /* Hide camera resolution captions */
    }
    .fulfilled-btn-disabled, .cleaned-btn-disabled {
        opacity: 0.5;
        pointer-events: none;
    }
    /* Camera modal adjustments */
    .modal-dialog-camera {
        max-width: 800px;
    }
    @if(!empty($isAdminView))
    /* ADMIN only: the AI badge sits on top of the fulfillment photo, in its top-left corner.
       .driver-photo-frame is a box that hugs the photo (position: relative), and the badge
       wrapper is pinned inside it (position: absolute), so the badge always overlays the image
       whatever its size. Left out of driver pages, which never show AI badges. */
    .driver-photo-frame {
        position: relative;
        display: inline-block;
        max-width: 100%;
    }
    .driver-ai-badge-wrap {
        position: absolute;
        top: 0.5rem;
        left: 0.5rem;
        z-index: 2;
        display: flex;
        flex-wrap: wrap;
        gap: 0.25rem;
    }
    /* A soft shadow keeps the badge readable on bright or busy photos. */
    .driver-ai-badge-wrap .badge {
        box-shadow: 0 1px 3px rgba(0, 0, 0, 0.45);
    }
    /* Clicking the photo opens the same AI details window as clicking its badge, so show a
       hand cursor on the photo. :has(.driver-ai-badge) limits this to photos that really carry
       an AI badge: an old, never-scanned photo has no badge, does nothing on click, and keeps
       the normal arrow cursor. */
    .driver-photo-frame:has(.driver-ai-badge) .fulfillment-thumbnail {
        cursor: pointer;
    }
    @endif
    /* Fulfillment image thumbnail size for desktop */
    @media (min-width: 768px) {
        .fulfillment-thumbnail {
            max-width: 300px;
            height: auto;
            margin: 0;
            display: block;
        }
        .cleaned-thumbnail {
            max-width: 300px;
            height: auto;
            margin: 0;
            display: block;
        }
    }
    @media (max-width: 850px) {
        .modal-dialog-camera {
            max-width: 95%;
            margin: 1.75rem auto;
        }
        #camera-container {
            max-height: 50vh;
        }
        .modal-body {
            padding: 10px;
        }
        .camera-controls {
            margin-top: 5px;
            position: relative;
            bottom: auto;
            left: auto;
            right: auto;
            z-index: 1050;
        }
        .modal-footer {
            padding: 0.5rem;
        }
    }

    /* Specific adjustments for tall/narrow screens (9:16 aspect ratio) */
    @media (max-width: 768px) and (min-aspect-ratio: 9/16) {
        #camera-container {
            max-height: 55vh;
        }
    }

    @media (max-width: 768px) and (max-aspect-ratio: 9/16) {
        #camera-container {
            max-height: 55vh; /* Increased from 40vh */
        }
        .camera-controls {
            margin-top: 10px;
        }
        #capture-btn, #retake-btn, #upload-btn {
            width: 60px;
            height: 60px;
            margin: 0 5px 5px 5px;
        }
        .camera-overlay {
            font-size: 2rem;
            width: 70px;
            height: 70px;
        }
        .modal-body {
            display: flex;
            flex-direction: column;
            padding-bottom: 5px;
        }
        .modal-footer .btn {
            padding: 0.25rem 0.5rem;
            font-size: 0.875rem;
        }
        .camera-resolution {
            margin-bottom: 5px;
        }
        /* Add some space below camera container */
        #camera-container {
            margin-bottom: 15px;
        }
    }
</style>
@endsection

@section('content')
{{-- AppBridge v4 Title Bar for Shopify admin (menu=1) --}}
@if(! request()->attributes->get('master_frame') && (int) request('menu') === 1)
{{-- AppBridge v4 App Nav - Global Navigation Menu --}}
@include('partials.app_nav')

<s-page heading="Drivers">
    @include('partials.app_page_actions', ['primaryAction' => ['label' => 'Kitchen', 'path' => '/kitchen/ADMIN?menu=1']])
</s-page>
@endif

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
        
        <!-- Empty div for balance (optional) -->
        <div></div>
    </div>
</nav>
<br>
@endif
<div class="container-full p-2">
    <div class="row">
        <div class="col-12">
            <h5 @if(request()->attributes->get('master_frame') || (int) request('menu') === 1) class="admin-help-label" @endif>PreOrders & Immediate Inventory
                @if(request()->attributes->get('master_frame') || (int) request('menu') === 1)
                @include('partials.admin_help_tooltip', ['text' => 'Drivers use this view to see each location\'s active orders, open maps directions, mark fulfillment, and confirm cleaning when a location is finished.'])
                @endif
            </h5>
        </div>
    </div>
    @if(request()->attributes->get('master_frame') || (int) request('menu') === 1)
    <div class="admin-help-row">
        <span class="fw-semibold">Page help</span>
        @include('partials.admin_help_tooltip', ['text' => 'Accordion cards group locations by store in admin mode. Open a location to access the operational buttons and order details for that stop.'])
    </div>
    @endif

    {{-- "Search location" box: ADMIN drivers page only (never on a store's own drivers page).
         It hides every location card (data-admin-location-search-item) whose name does not
         contain the typed text, and hides a whole store section (data-admin-location-search-group)
         when none of its locations are left. --}}
    @if(!empty($isAdminView))
    <div class="row">
        @include('partials.admin_location_search', ['class' => 'col-12 col-md-6 col-lg-4'])
    </div>
    @endif

    {{-- Check if this is ADMIN view with store grouping --}}
    @if(isset($isAdminView) && $isAdminView && !empty($storesData))
        {{-- Loop through each store and display its locations grouped together --}}
        @foreach($storesData as $storeIndex => $storeGroup)
            {{-- One wrapper per store (its heading + its accordion) so the ADMIN location search
                 can hide the whole store section when none of its locations match. --}}
            <div data-admin-location-search-group>
            <div class="row mt-4">
                <div class="col-12">
                    {{-- Store heading with distinctive styling --}}
                    <h5 class="pb-2 mb-3">
                        🏪 {{ $storeGroup['store']->name }} <span class="badge bg-secondary">{{ $storeGroup['locations']->count() }}</span>
                    </h5>
                </div>
            </div>

            <div class="row">
                <div class="col-12">
                    {{-- Accordion for this specific store's locations --}}
                    {{-- Use unique accordion ID per store to prevent conflicts --}}
                    <div id="accordion-store-{{ $storeIndex }}" class="accordion mb-4">
                        @foreach($storeGroup['locations'] as $locationObj)
                            @php
                                $location = $locationObj->name;
                                // Check if this location exists in our processed data
                                if (!isset($arrData[$location])) {
                                    continue; // Skip if location has no data
                                }
                                $arrProducts = $arrData[$location];
                                // Generate a unique index combining store and location
                                $uniqueIndex = $storeIndex . '-' . $loop->index;
                            @endphp

                            {{-- data-location-name lets the ADMIN location search show/hide this card. --}}
                            <div class="accordion-item" data-admin-location-search-item data-location-name="{{ $location }}">
                                <div class="accordion-header" id="heading{{ $uniqueIndex }}">
                                    <h5 class="mb-0 ">
                                        @php
                                            $bgCleaned = $arrProducts['is_cleaned'] ? '' : '<div class="spinner-grow text-danger" role="status">  <span class="visually-hidden">Loading...</span></div>';
                                            $bgColor = $arrProducts['is_fulfilled'] ? 'bg-success-subtle' : 'bg-light';
                                        @endphp
                                        <button class="accordion-button {{ $bgColor }}  d-flex justify-content-center align-items-center text-center fw-bold" data-bs-toggle="collapse" data-bs-target="#collapse{{ $uniqueIndex }}" aria-expanded="false" aria-controls="collapse{{ $uniqueIndex }}">
                                            {!! $bgCleaned !!}   &nbsp; {{ ($loop->index + 1) . ". " . $location }}  &nbsp; <span class="badge bg-primary">{{ $arrTotalOrders[$location]['total_orders_count'] }}</span> &nbsp; <span class="text-white">{{ $arrProducts['location_data']['driver_fulfillment_time'] }}</span>
                                        </button>
                                    </h5>
                                </div>

                                <div id="collapse{{ $uniqueIndex }}" class="accordion-collapse collapse" aria-labelledby="heading{{ $uniqueIndex }}" data-bs-parent="#accordion-store-{{ $storeIndex }}">
                                    <div class="accordion-body">
                                        <p>{!! $arrProducts['location_data']['address'] !!}</p>

                                        <div class="d-flex flex-column flex-md-row gap-2 justify-content-center w-100">
                                                <button
                                                    type="button"
                                                    class="btn btn-primary open-google-maps flex-grow-1"
                                                    data-address="{{ ($arrProducts['location_data']['maps_directions']) ? $arrProducts['location_data']['maps_directions'] : '' }}"
                                                    data-latitude="{{ ($arrProducts['location_data']['latitude']) ? $arrProducts['location_data']['latitude'] : '' }}"
                                                    data-longitude="{{ ($arrProducts['location_data']['longitude']) ? $arrProducts['location_data']['longitude'] : '' }}">
                                                    <i class="fa-solid fa-map-location-dot"></i> Open in Google Maps
                                                </button>
                                                <button
                                                    type="button"
                                                    class="btn btn-success mark-fulfilled {{ $arrProducts['is_fulfilled'] ? 'fulfilled-btn-disabled' : '' }} flex-grow-1"
                                                    data-location="{{ $location }}">
                                                    <i class="fa-solid fa-truck-fast"></i> {{ $arrProducts['is_fulfilled'] ? 'Fulfilled' : 'Fulfill' }}
                                                </button>
                                                <button
                                                    type="button"
                                                    class="btn {{ $arrProducts['is_cleaned'] ? 'btn-success' : 'btn-danger' }} mark-cleaned {{ $arrProducts['is_cleaned'] ? 'cleaned-btn-disabled' : '' }} flex-grow-1"
                                                    data-location="{{ $location }}">
                                                    <i class="fa-solid fa-broom"></i> {{ $arrProducts['is_cleaned'] ? 'Cleaned ' . $arrProducts['cleaning_time'] : 'Clean' }}
                                                </button>
                                            </div>

                                            <div class="map_canvas mb-3" style="height: 400px; width: 100%;">
                                                <div id="map{{ $uniqueIndex }}" style="height: 100%; width: 100%; text-align:center;">
                                                    <div class="spinner-border spinner-border-sm text-danger loading-spinner" role="status">
                                                        <span class="visually-hidden">Loading...</span>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                        <br>

                                        <h6>IMMEDIATE INVENTORY</h6>
                                        <div class="row">
                                            @php
                                                $productCount = 0;
                                            @endphp
                                            @if(!empty($arrProducts))
                                                @foreach($arrProducts['immediate_inventory_slot']['products'] as $productName => $quantity)
                                                    @if($productCount < 4)
                                                        <div class="col-12 col-sm-6">
                                                            <div class="row">
                                                                <div class="col-4 border border-secondary p-2 location-{{ $productCount+1 }} text-center column-qty">
                                                                        {{ $quantity }}
                                                                </div>
                                                                <div class="col-8 border border-secondary p-2 location-{{ $productCount+1 }} text-center column-product">
                                                                        {{ $productName }}
                                                                </div>
                                                            </div>
                                                        </div>
                                                        @php
                                                            $productCount++;
                                                        @endphp
                                                    @else
                                                        @break
                                                    @endif
                                                @endforeach
                                            @endif

                                            @for($i = $productCount; $i < 4; $i++)
                                            <div class="col-12 col-sm-6 col-lg-3">
                                                <div class="row">
                                                    <div class="col-4">
                                                        &nbsp;
                                                    </div>
                                                    <div class="col-8">
                                                        &nbsp;
                                                    </div>
                                                </div>
                                            </div>
                                            @endfor
                                        </div>


                                        <h6>PREORDER</h6>
                                        <div class="row">
                                            @php
                                                $productCount = 0;
                                            @endphp
                                            @if(!empty($arrProducts))
                                                @foreach($arrProducts['preorder_slot']['products'] as $productName => $quantity)
                                                    <div class="col-12 col-sm-6 col-lg-3">
                                                        <div class="row">
                                                            <div class="col-4 border border-secondary p-2 location-{{ $productCount+1 }} text-center column-qty">
                                                                    {{ $quantity }}
                                                            </div>
                                                            <div class="col-8 border border-secondary p-2 location-{{ $productCount+1 }} text-center column-product">
                                                                    {{ $productName }}
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @php
                                                        $productCount++;
                                                    @endphp
                                                @endforeach
                                            @endif

                                            @for($i = $productCount; $i < 4; $i++)
                                            <div class="col-12 col-sm-6 col-lg-3">
                                                <div class="row">
                                                    <div class="col-4">
                                                        &nbsp;
                                                    </div>
                                                    <div class="col-8">
                                                        &nbsp;
                                                    </div>
                                                </div>
                                            </div>
                                            @endfor
                                        </div>

                                        <div class="row mt-3">
                                            @if(isset($arrProducts['is_fulfilled']) && $arrProducts['is_fulfilled'] && isset($arrProducts['fulfillment_image']))
                                            <div class="col-12 col-sm-6 col-lg-3">
                                                <h6>FULFILLMENT ATTACHED PHOTO</h6>
                                                {{-- The frame hugs the photo so the AI badge can sit on its top-left corner. --}}
                                                <div class="driver-photo-frame">
                                                    <img data-driver-image-src="{{ $arrProducts['fulfillment_image'] }}" loading="lazy" decoding="async" class="img-fluid img-thumbnail fulfillment-thumbnail" alt="FULFILLMENT ATTACHED PHOTO">
                                                    {{-- AI fridge-check badge. The controller only fills fulfillment_ai on the ADMIN
                                                         page (driver pages keep it null), so this block never renders for drivers.
                                                         The badge markup lives in ONE partial, reused by the live-status poller and
                                                         the upload response, so every copy of the badge looks exactly the same. --}}
                                                    @if(!empty($arrProducts['fulfillment_ai']))
                                                        @include('partials.driver_ai_badge', [
                                                            'ai' => $arrProducts['fulfillment_ai'],
                                                            'fulfillmentId' => $arrProducts['fulfillment_ai']['id'],
                                                            'imageUrl' => $arrProducts['fulfillment_image'],
                                                        ])
                                                    @endif
                                                </div>
                                            </div>
                                            @endif

                                            @if(isset($arrProducts['is_cleaned']) && $arrProducts['is_cleaned'] && isset($arrProducts['cleaned_image']))
                                                <div class="col-12 col-sm-6 col-lg-3">
                                                    <h6>CLEANING ATTACHED PHOTO</h6>
                                                    <img data-driver-image-src="{{ $arrProducts['cleaned_image'] }}" loading="lazy" decoding="async" class="img-fluid img-thumbnail cleaned-thumbnail" alt="CLEANING ATTACHED PHOTO">
                                                </div>
                                            @endif
                                        </div>

                                    </div>
                                </div>
                        @endforeach
                    </div>
                </div>
            </div>
            </div>
        @endforeach
    @else
        {{-- Original flat accordion view for non-ADMIN or when store grouping is not available --}}
        <div class="row">
            <div class="col-12">
                <div id="accordion" class="accordion">
                    @foreach($arrData as $location => $arrProducts)
                        {{-- The ADMIN page falls back to this flat list when no store grouping is
                             available, so the card carries the search markers here too (harmless on
                             store pages, which have no search box). --}}
                        <div class="accordion-item" data-admin-location-search-item data-location-name="{{ $location }}">
                            <div class="accordion-header" id="heading{{ $loop->index }}">
                                <h5 class="mb-0 ">
                                    @php
                                        $bgCleaned = $arrProducts['is_cleaned'] ? '' : '<div class="spinner-grow text-danger" role="status">  <span class="visually-hidden">Loading...</span></div>';
                                        $bgColor = $arrProducts['is_fulfilled'] ? 'bg-success-subtle' : 'bg-light';
                                    @endphp
                                    <button class="accordion-button {{ $bgColor }}  d-flex justify-content-center align-items-center text-center fw-bold" data-bs-toggle="collapse" data-bs-target="#collapse{{ $loop->index }}" aria-expanded="false" aria-controls="collapse{{ $loop->index }}">
                                        {!! $bgCleaned !!}   &nbsp; {{ ($loop->index + 1) . ". " . $location }}  &nbsp; <span class="badge bg-primary">{{ $arrTotalOrders[$location]['total_orders_count'] }}</span> &nbsp; <span class="text-white">{{ $arrProducts['location_data']['driver_fulfillment_time'] }}</span>
                                    </button>
                                </h5>
                            </div>

                            <div id="collapse{{ $loop->index }}" class="accordion-collapse collapse" aria-labelledby="heading{{ $loop->index }}" data-bs-parent="#accordion">
                                <div class="accordion-body">
                                    <p>{!! $arrProducts['location_data']['address'] !!}</p>

                                            <div class="d-flex flex-column flex-md-row gap-2 justify-content-center w-100">
                                                <button
                                                    type="button"
                                                    class="btn btn-primary open-google-maps flex-grow-1"
                                                    data-address="{{ ($arrProducts['location_data']['maps_directions']) ? $arrProducts['location_data']['maps_directions'] : '' }}"
                                                    data-latitude="{{ ($arrProducts['location_data']['latitude']) ? $arrProducts['location_data']['latitude'] : '' }}"
                                                    data-longitude="{{ ($arrProducts['location_data']['longitude']) ? $arrProducts['location_data']['longitude'] : '' }}">
                                                    <i class="fa-solid fa-map-location-dot"></i> Open in Google Maps
                                                </button>
                                                <button
                                                    type="button"
                                                    class="btn btn-success mark-fulfilled {{ $arrProducts['is_fulfilled'] ? 'fulfilled-btn-disabled' : '' }} flex-grow-1"
                                                    data-location="{{ $location }}">
                                                    <i class="fa-solid fa-truck-fast"></i> {{ $arrProducts['is_fulfilled'] ? 'Fulfilled' : 'Fulfill' }}
                                                </button>
                                                <button
                                                    type="button"
                                                    class="btn {{ $arrProducts['is_cleaned'] ? 'btn-success' : 'btn-danger' }} mark-cleaned {{ $arrProducts['is_cleaned'] ? 'cleaned-btn-disabled' : '' }} flex-grow-1"
                                                    data-location="{{ $location }}">
                                                    <i class="fa-solid fa-broom"></i> {{ $arrProducts['is_cleaned'] ? 'Cleaned ' . $arrProducts['cleaning_time'] : 'Clean' }}
                                                </button>
                                            </div>

                                        <div class="map_canvas mb-3" style="height: 400px; width: 100%;">
                                            <div id="map{{ $loop->index }}" style="height: 100%; width: 100%; text-align:center;">
                                                <div class="spinner-border spinner-border-sm text-danger loading-spinner" role="status">
                                                    <span class="visually-hidden">Loading...</span>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                    <br>

                                    <h6>IMMEDIATE INVENTORY</h6>
                                    <div class="row">
                                        @php
                                            $productCount = 0;
                                        @endphp
                                        @if(!empty($arrProducts))
                                            @foreach($arrProducts['immediate_inventory_slot']['products'] as $productName => $quantity)
                                                @if($productCount < 4)
                                                    <div class="col-12 col-sm-6 col-lg-3">
                                                        <div class="row">
                                                            <div class="col-4 border border-secondary p-2 location-{{ $productCount+1 }} text-center column-qty">
                                                                    {{ $quantity }}
                                                            </div>
                                                            <div class="col-8 border border-secondary p-2 location-{{ $productCount+1 }} text-center column-product">
                                                                    {{ $productName }}
                                                            </div>
                                                        </div>
                                                    </div>
                                                    @php
                                                        $productCount++;
                                                    @endphp
                                                @else
                                                    @break
                                                @endif
                                            @endforeach
                                        @endif

                                        @for($i = $productCount; $i < 4; $i++)
                                        <div class="col-12 col-sm-6 col-lg-3">
                                            <div class="row">
                                                <div class="col-4">
                                                    &nbsp;
                                                </div>
                                                <div class="col-8">
                                                    &nbsp;
                                                </div>
                                            </div>
                                        </div>
                                        @endfor
                                    </div>


                                    <h6>PREORDER</h6>
                                    <div class="row">
                                        @php
                                            $productCount = 0;
                                        @endphp
                                        @if(!empty($arrProducts))
                                            @foreach($arrProducts['preorder_slot']['products'] as $productName => $quantity)
                                                <div class="col-12 col-sm-6 col-lg-3">
                                                    <div class="row">
                                                        <div class="col-4 border border-secondary p-2 location-{{ $productCount+1 }} text-center column-qty">
                                                                {{ $quantity }}
                                                        </div>
                                                        <div class="col-8 border border-secondary p-2 location-{{ $productCount+1 }} text-center column-product">
                                                                {{ $productName }}
                                                        </div>
                                                    </div>
                                                </div>
                                                @php
                                                    $productCount++;
                                                @endphp
                                            @endforeach
                                        @endif

                                        @for($i = $productCount; $i < 4; $i++)
                                        <div class="col-12 col-sm-6 col-lg-3">
                                            <div class="row">
                                                <div class="col-4">
                                                    &nbsp;
                                                </div>
                                                <div class="col-8">
                                                    &nbsp;
                                                </div>
                                            </div>
                                        </div>
                                        @endfor
                                    </div>

                                    <div class="row mt-3">
                                        @if(isset($arrProducts['is_fulfilled']) && $arrProducts['is_fulfilled'] && isset($arrProducts['fulfillment_image']))
                                        <div class="col-12 col-sm-6 col-lg-3">
                                            <h6>FULFILLMENT ATTACHED PHOTO</h6>
                                            <img data-driver-image-src="{{ $arrProducts['fulfillment_image'] }}" loading="lazy" decoding="async" class="img-fluid img-thumbnail fulfillment-thumbnail" alt="FULFILLMENT ATTACHED PHOTO">
                                        </div>
                                        @endif

                                        @if(isset($arrProducts['is_cleaned']) && $arrProducts['is_cleaned'] && isset($arrProducts['cleaned_image']))
                                            <div class="col-12 col-sm-6 col-lg-3">
                                                <h6>CLEANING ATTACHED PHOTO</h6>
                                                <img data-driver-image-src="{{ $arrProducts['cleaned_image'] }}" loading="lazy" decoding="async" class="img-fluid img-thumbnail cleaned-thumbnail" alt="CLEANING ATTACHED PHOTO">
                                            </div>
                                        @endif
                                    </div>

                                </div>
                            </div>
                        @endforeach
                    </div>
            </div>
        </div>
    @endif
</div>

<!-- Camera Capture Modal -->
<div class="modal fade" id="cameraModal" tabindex="-1" aria-labelledby="cameraModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-camera">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="cameraModalLabel">Mark as Fulfilled</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="camera-container">
                    <video id="camera-preview" autoplay playsinline></video>
                    {{-- Yellow framing guide (border + 3x3 grid) laid over the live video by JS.
                         Purely visual and decorative, so hidden from assistive tech. --}}
                    <div id="camera-guide" aria-hidden="true"></div>
                    <img id="captured-image" alt="Captured Image">
                    <div class="camera-overlay">
                        <i class="fa-solid fa-camera"></i>
                    </div>
                    <input type="hidden" id="location-input">
                    <input type="hidden" id="action_type">
                    <input type="file" id="file-input" accept="image/*" style="display: none;">
                </div>
                <div class="camera-controls">
                    <button id="capture-btn" class="btn btn-primary">
                        <i class="fa-solid fa-camera"></i> <span class="d-none d-md-inline">Capture</span>
                    </button>
                    <button id="upload-btn" class="btn btn-info">
                        <i class="fa-solid fa-upload"></i> <span class="d-none d-md-inline">Upload</span>
                    </button>
                    <button id="retake-btn" class="btn btn-secondary" style="display:none;">
                        <i class="fa-solid fa-rotate"></i> <span class="d-none d-md-inline">Retake</span>
                    </button>
                </div>
                <div id="submission-message"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" id="submit-image" class="btn btn-success" disabled>
                    <i class="fa-solid fa-paper-plane"></i> <span>Submit</span>
                </button>
            </div>
        </div>
    </div>
</div>

{{-- AI fridge-check details modal. Only the ADMIN drivers page renders this (the badges that
     open it exist only there). It shows the photo with detection boxes drawn on a canvas, the
     food-box count with a per-label breakdown, an info-only sauce/chopstick/packet table, and a
     model/time footer. Opened by clicking a .driver-ai-badge. Every value from the scan is put
     in with .text() in JS (never .html()), so detection/product strings can never inject markup. --}}
@if(!empty($isAdminView))
<div class="modal fade" id="driverAiModal" tabindex="-1" aria-labelledby="driverAiModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="driverAiModalLabel">AI fridge check</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                {{-- The original fulfillment photo, shown as-is (no boxes or labels drawn on it).
                     The w-100 class scales it to fit the modal. --}}
                <img id="driver-ai-photo" class="w-100 border mb-3" alt="Fulfillment photo">
                {{-- One-line human summary (the box count, or the pending/failed message). --}}
                <div id="driver-ai-summary" class="mb-3"></div>

                {{-- Kraft bowls: the headline count, then one row per readable bowl label. These
                     are the kraft bowls found inside the guide; bowls whose label could not be
                     read are grouped as "Label not readable". The Kaggle GPU counter does not read
                     sticker labels at all, so when NO inside-guide bowl carries a product/label the
                     whole per-label table below is hidden by JS (every row would just say "Label not
                     readable"); it is shown only when at least one label was actually read. The
                     client only uses the AI for kraft bowls, so no other items are shown. Filled in by JS. --}}
                <h6>Kraft bowls <small class="text-muted">(inside the border)</small></h6>
                <p class="mb-2"><span class="fs-5 fw-bold" id="driver-ai-box-total"></span> bowls</p>
                <div class="table-responsive" id="driver-ai-label-table">
                    <table class="table table-sm table-bordered mb-0">
                        <thead>
                            <tr>
                                <th>Bowl label</th>
                                <th class="text-end">Bowls</th>
                            </tr>
                        </thead>
                        <tbody id="driver-ai-boxes"></tbody>
                    </table>
                </div>
            </div>
            <div class="modal-footer">
                {{-- Model name/version, scan duration and the time it finished. --}}
                <small class="text-muted me-auto" id="driver-ai-model-info"></small>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>
@endif
@endsection

@section('scripts')
    @parent
    @include('partials.app_navigation')

    <script src="https://maps.googleapis.com/maps/api/js?key=AIzaSyDFGRlqpzt4EZKMT9f65pHWsI_hza6QNQ0&libraries=places&loading=async"></script>
    <script src="https://cdnjs.cloudflare.com/ajax/libs/jquery/3.7.1/jquery.min.js" integrity="sha512-v2CJ7UaYy4JwqLDIrZUI/4hqeoQieOmAZNXBeQyjo21dadnwR+8ZaIJVT8EE2iyI61OV8e6M8PP2/4hpQINQ/g==" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <script>
        // Save current page scroll position before reload
        $(window).on('beforeunload', function() {
            localStorage.setItem('scrollPosition', $(window).scrollTop());
        });

        // Function to store open accordion items
        // Works for both flat accordion and store-grouped accordions
        function storeAccordionState() {
            var openItems = [];
            $('.accordion-collapse.show').each(function() {
                openItems.push($(this).attr('id'));
            });
            localStorage.setItem('openAccordionItems', JSON.stringify(openItems));
        }

        // Function to restore open accordion items
        // Handles both flat accordion structure (non-ADMIN) and store-grouped structure (ADMIN)
        function restoreAccordionState() {
            var openItems = localStorage.getItem('openAccordionItems');
            if (openItems) {
                try {
                    openItems = JSON.parse(openItems);
                    // Open saved accordion items - works for both structures
                    openItems.forEach(function(itemId) {
                        $('#' + itemId).addClass('show');
                        $('[data-bs-target="#' + itemId + '"]').attr('aria-expanded', 'true').removeClass('collapsed');
                    });
                } catch (e) {
                    console.error("Error parsing stored accordion state:", e);
                }
            } else {
                // If no stored state, open first item by default (initial page load only)
                // For flat accordion structure
                if ($('#collapse0').length) {
                    $('#collapse0').addClass('show');
                    $('[data-bs-target="#collapse0"]').attr('aria-expanded', 'true');
                }
                // For store-grouped structure, open first location of first store
                else if ($('#collapse0-0').length) {
                    $('#collapse0-0').addClass('show');
                    $('[data-bs-target="#collapse0-0"]').attr('aria-expanded', 'true');
                }
            }

            // Restore scroll position
            var scrollPosition = localStorage.getItem('scrollPosition');
            if (scrollPosition) {
                $(window).scrollTop(scrollPosition);
            }

            loadDriverAttachedImages($('.accordion-collapse.show'));
        }

        function loadDriverAttachedImages(container) {
            $(container).find('img[data-driver-image-src]').each(function() {
                const imageUrl = $(this).data('driver-image-src');

                if (imageUrl && !$(this).attr('src')) {
                    $(this).attr('src', imageUrl);
                }
            });
        }

        // Set up reload interval with preserved state
        var reloadTimer;
        var reloadInterval = 60000; // 1 minute in milliseconds

        function startReloadTimer() {
            if (reloadTimer) clearInterval(reloadTimer);
            reloadTimer = setInterval(function() {
                storeAccordionState();
                window.location.reload();
            }, reloadInterval);
        }

        function pauseReloadTimer() {
            if (reloadTimer) {
                clearInterval(reloadTimer);
                reloadTimer = null;
            }
        }

        // Start the timer initially
        startReloadTimer();

        // Listen for accordion changes to store state
        $(document).on('shown.bs.collapse', '.accordion-collapse', function() {
            storeAccordionState();
            loadDriverAttachedImages(this);
        });

        $(document).on('hidden.bs.collapse', '.accordion-collapse', function() {
            storeAccordionState();
        });

        function initMap() {
            $(document).on('click', '.map_button', function() {
                var button = $(this);
                var mapCanvas = button.parent().parent().parent().find('.map_canvas');
                var mapDiv = mapCanvas.find('[id^="map"]');

                if (mapDiv.length === 0) {
                    console.error("Map div not found for this button.");
                    return;
                }

                if (mapCanvas.is(':hidden')) {
                    mapCanvas.show();
                    var latitude = parseFloat(button.data('latitude'));
                    var longitude = parseFloat(button.data('longitude'));
                    var address = button.data('address');

                    if (!isNaN(latitude) && !isNaN(longitude)) {
                        // Use latitude and longitude if available
                        initializeMap(mapDiv[0], { lat: latitude, lng: longitude });
                    } else if (address) {
                        // Use address if latitude and longitude are not available
                        geocodeAddress(address, function(location) {
                            initializeMap(mapDiv[0], location);
                        });
                    } else {
                        console.error("No valid location data provided.");
                    }
                } else {
                    mapCanvas.hide();
                }
            });

            $(document).on('click', '.open-google-maps', function() {
                const latitude = $(this).data('latitude');
                const longitude = $(this).data('longitude');
                const address = $(this).data('address') || '';

                let googleMapsUrl = '';

                // Construct the appropriate URL
                if (latitude && longitude) {
                    // Use latitude & longitude for better accuracy
                    googleMapsUrl = `https://www.google.com/maps/dir/?api=1&destination=${latitude},${longitude}`;
                } else {
                    // Fallback to address
                    const encodedAddress = encodeURIComponent(address.trim());
                    googleMapsUrl = `https://www.google.com/maps/dir/?api=1&destination=${encodedAddress}`;
                }

                // Check if we're on a mobile device
                const isMobile = /Android|webOS|iPhone|iPad|iPod|BlackBerry|IEMobile|Opera Mini/i.test(navigator.userAgent);
                
                if (isMobile) {
                    // For mobile devices, try to open in the native app first
                    const androidMapsUrl = latitude && longitude 
                        ? `geo:${latitude},${longitude}?q=${latitude},${longitude}`
                        : `geo:0,0?q=${encodeURIComponent(address.trim())}`;
                    
                    // Create a temporary link to trigger the app
                    const tempLink = document.createElement('a');
                    tempLink.href = androidMapsUrl;
                    tempLink.style.display = 'none';
                    document.body.appendChild(tempLink);
                    tempLink.click();
                    document.body.removeChild(tempLink);
                    
                    // Fallback to web version after a short delay
                    // setTimeout(function() {
                    //     window.open(googleMapsUrl, '_blank');
                    // }, 1000);
                } else {
                    // For desktop, just open the web version
                    window.open(googleMapsUrl, '_blank');
                }
            });
        }

        function initializeMap(mapDiv, location) {
            if (!mapDiv || !(mapDiv instanceof HTMLElement)) {
                console.error("Invalid mapDiv element:", mapDiv);
                return;
            }

            var map = new google.maps.Map(mapDiv, {
                center: location,
                zoom: 15
            });
            new google.maps.Marker({
                position: location,
                map: map
            });

            google.maps.event.addListenerOnce(map, 'idle', function() {
                $(".loading-spinner").hide();
            });
        }

        function geocodeAddress(address, callback) {
            var geocoder = new google.maps.Geocoder();
            geocoder.geocode({ 'address': address }, function(results, status) {
                if (status === 'OK') {
                    var location = results[0].geometry.location;
                    callback({ lat: location.lat(), lng: location.lng() });
                } else {
                    console.error('Geocode was not successful: ' + status);
                }
            });
        }

        // Camera Handling Code
        let stream = null;
        let cameraStream = null;
        let capturedImageData = null;
        // Upload sizing now comes from config/driver_ai.php instead of being hardcoded.
        // The browser now keeps a BIGGER, higher-quality copy (upload_max_dimension /
        // upload_jpeg_quality) so the server's AI label step can read the small sticker
        // text on the kraft boxes. The server still makes its own 1280px copy for the
        // on-page thumbnail, so the drivers page itself stays light to load.
        const driverImageMaxDimension = @json((int) config('driver_ai.upload_max_dimension'));
        const driverImageJpegQuality = @json((float) config('driver_ai.upload_jpeg_quality'));

        // True only on the ADMIN drivers page. The fulfilled-upload handler uses it to decide
        // whether to drop in a live AI badge; driver (store-uuid) pages never get any AI markup.
        const driverIsAdminView = @json(!empty($isAdminView));

        // Camera guide geometry (the yellow border + 3x3 grid on the live preview).
        // driverGuideInset = how far the guide sits in from each edge, as a fraction of
        // the picture (0.05 = 5%), read straight from config so nothing is hardcoded.
        const driverGuideInset = @json((float) config('driver_ai.guide_inset'));
        // The guide as a normalized {x,y,w,h} rectangle inside the full frame. Because the
        // WHOLE camera frame is drawn to the capture canvas and the server keeps the aspect
        // ratio, these same normalized numbers also describe where the guide sits inside the
        // saved photo, which is why we can send them to the server as guide_rect.
        const driverGuideRect = { x: driverGuideInset, y: driverGuideInset, w: 1 - (2 * driverGuideInset), h: 1 - (2 * driverGuideInset) };
        // Remembers the guide rect for the frame that was actually captured/submitted: a live
        // capture keeps driverGuideRect, a gallery upload clears it to null (no guide sent).
        let capturedGuideRect = null;

        // Initialize camera functionality
        function initCamera() {
            // Mark fulfilled button click handler
            $(document).on('click', '.mark-fulfilled', function() {
                const locationName = $(this).data('location');
                $('#action_type').val('fulfilled');
                $('#cameraModalLabel').text('Mark as Fulfilled');
                $('#location-input').val(locationName);
                $('#cameraModal').modal('show');
                startCamera();
            });

            $(document).on('click', '.mark-cleaned', function() {
                const locationName = $(this).data('location');
                $('#action_type').val('cleaned');
                $('#cameraModalLabel').text('Mark as Cleaned');
                $('#location-input').val(locationName);
                $('#cameraModal').modal('show');
                startCamera();
            });

            // Capture button click handler
            $('#capture-btn').on('click', function() {
                captureImage();
            });

            // Retake button click handler
            $('#retake-btn').on('click', function() {
                retakeImage();
            });

            // Upload button click handler
            $('#upload-btn').on('click', function() {
                $('#file-input').click();
            });

            // File input change handler
            $('#file-input').on('change', function(e) {
                const file = e.target.files[0];
                if (file && file.type.startsWith('image/')) {
                    handleFileUpload(file);
                } else if (file) {
                    $('#submission-message').html('<div class="alert alert-danger">Please select a valid image file.</div>');
                }
            });

            // Submit button click handler
            $('#submit-image').on('click', function() {
                submitImage();
            });

            // Modal show event - pause reload timer
            $('#cameraModal').on('show.bs.modal', function() {
                pauseReloadTimer();
            });

            // Modal close event - cleanup camera resources and resume reload timer
            $('#cameraModal').on('hidden.bs.modal', function() {
                stopCamera();
                resetCameraUI();
                startReloadTimer();
            });

            // Keep the yellow guide laid exactly over the live picture. Its position depends
            // on the video's displayed size, which can change at these moments: when the
            // stream's metadata/playback starts, if the element resizes, once the modal has
            // finished opening (sizes are only real when it is visible), and on window
            // resize/rotate. We bind these here, separately from the three onloadedmetadata
            // fallbacks in startCamera(), so that existing camera-start logic is untouched.
            $('#camera-preview').on('loadedmetadata playing resize', positionCameraGuide);
            $('#cameraModal').on('shown.bs.modal', positionCameraGuide);
            $(window).on('resize orientationchange', positionCameraGuide);
        }

        // Start camera stream
        function startCamera() {
            resetCameraUI(); // Reset UI elements to their initial state

            // Set higher constraints for full HD
            const highResConstraints = {
                video: {
                    facingMode: 'environment',
                    width: { min: 1280, ideal: 1920, max: 3840 },
                    height: { min: 720, ideal: 1080, max: 2160 }
                },
                audio: false
            };

            if (navigator.mediaDevices && navigator.mediaDevices.getUserMedia) {
                // Try to get the supported constraints
                const supportedConstraints = navigator.mediaDevices.getSupportedConstraints();
                console.log('Supported constraints:', supportedConstraints);

                // Get a list of available video devices
                navigator.mediaDevices.enumerateDevices()
                    .then(devices => {
                        const videoDevices = devices.filter(device => device.kind === 'videoinput');
                        console.log('Available video devices:', videoDevices);

                        // Proceed with camera access
                        return navigator.mediaDevices.getUserMedia(highResConstraints);
                    })
                    .then(function(mediaStream) {
                        cameraStream = mediaStream;
                        const video = document.getElementById('camera-preview');
                        video.srcObject = mediaStream;

                        // Get the actual resolution from the track settings
                        const videoTrack = mediaStream.getVideoTracks()[0];
                        const capabilities = videoTrack.getCapabilities();
                        const settings = videoTrack.getSettings();

                        console.log('Camera capabilities:', capabilities);
                        console.log('Camera settings:', settings);
                        console.log('Camera resolution:', settings.width, 'x', settings.height);

                        // If we got a resolution below 720p, try to apply constraints again
                        if (settings.width < 1280 || settings.height < 720) {
                            console.log('Got lower resolution than expected, trying to apply constraints');

                            // Try to apply constraints again to get higher resolution
                            videoTrack.applyConstraints({
                                width: { min: 1280, ideal: 1920 },
                                height: { min: 720, ideal: 1080 }
                            }).then(() => {
                                // Check new resolution after applying constraints
                                const updatedSettings = videoTrack.getSettings();
                                console.log('Updated camera resolution:', updatedSettings.width, 'x', updatedSettings.height);
                            }).catch(e => {
                                console.log('Could not apply additional constraints:', e);
                            });
                        }

                        video.onloadedmetadata = function(e) {
                            video.play();
                            // Enable capture button only when camera is active
                            $('#capture-btn').prop('disabled', false);
                        };
                    })
                    .catch(function(err) {
                        console.error('Error accessing high-res camera:', err);
                        // Try with lower resolution if high resolution fails

                        const hdConstraints = {
                            video: {
                                facingMode: 'environment',
                                width: { min: 1280, ideal: 1280 },
                                height: { min: 720, ideal: 720 }
                            },
                            audio: false
                        };

                        navigator.mediaDevices.getUserMedia(hdConstraints)
                            .then(function(mediaStream) {
                                cameraStream = mediaStream;
                                const video = document.getElementById('camera-preview');
                                video.srcObject = mediaStream;

                                // Get and display the actual resolution for the fallback camera
                                const videoTrack = mediaStream.getVideoTracks()[0];
                                const settings = videoTrack.getSettings();
                                console.log('Fallback camera resolution:', settings.width, 'x', settings.height);

                                video.onloadedmetadata = function(e) {
                                    video.play();
                                    // Enable capture button only when camera is active
                                    $('#capture-btn').prop('disabled', false);
                                };
                            })
                            .catch(function(fallbackErr) {
                                console.error('Error accessing HD camera:', fallbackErr);
                                // Last resort - try with any resolution

                                const basicConstraints = {
                                    video: { facingMode: 'environment' },
                                    audio: false
                                };

                                navigator.mediaDevices.getUserMedia(basicConstraints)
                                    .then(function(mediaStream) {
                                        cameraStream = mediaStream;
                                        const video = document.getElementById('camera-preview');
                                        video.srcObject = mediaStream;

                                        const videoTrack = mediaStream.getVideoTracks()[0];
                                        const settings = videoTrack.getSettings();
                                        console.log('Basic camera resolution:', settings.width, 'x', settings.height);

                                        video.onloadedmetadata = function(e) {
                                            video.play();
                                            // Enable capture button only when camera is active
                                            $('#capture-btn').prop('disabled', false);
                                        };
                                    })
                                    .catch(function(basicErr) {
                                        $('#submission-message').html('<div class="alert alert-danger">Camera access error. Please allow camera access and try again. Error: ' + basicErr.message + '</div>');
                                        // Disable both capture and submit buttons if camera access fails
                                        $('#capture-btn').prop('disabled', true);
                                        $('#submit-image').prop('disabled', true);
                                    });
                            });
                    });
            } else {
                console.error('getUserMedia not supported');
                $('#submission-message').html('<div class="alert alert-danger">Camera access is not supported by your browser or the page is not loaded in a secure context (HTTPS).</div>');
                // Disable both capture and submit buttons if camera is not supported
                $('#capture-btn').prop('disabled', true);
                $('#submit-image').prop('disabled', true);
            }
        }

        // Stop camera stream
        function stopCamera() {
            if (cameraStream) {
                cameraStream.getTracks().forEach(track => {
                    track.stop();
                });
                cameraStream = null;
            }
        }

        // Work out where the live camera picture actually sits inside #camera-preview and lay
        // the yellow guide exactly over it. The <video> element is 100% wide with
        // object-fit:contain, so the real picture is "letterboxed" inside it: scaled to fit and
        // centred, leaving empty bars on the sides OR top/bottom. We redo the same contain maths
        // the browser does, then place #camera-guide using the normalized driverGuideRect.
        function positionCameraGuide() {
            const video = document.getElementById('camera-preview');
            const guide = document.getElementById('camera-guide');
            if (!video || !guide) {
                return;
            }

            // Only show the guide while a live camera is previewing. Hide it when there is no
            // active stream, when the video is hidden (a captured/uploaded still is showing),
            // or before the real sizes are known (any dimension is still zero).
            if (!cameraStream || video.style.display === 'none' ||
                !video.videoWidth || !video.videoHeight ||
                !video.clientWidth || !video.clientHeight) {
                guide.style.display = 'none';
                return;
            }

            // object-fit:contain scale = the single factor that fits the WHOLE frame in the box.
            const scale = Math.min(video.clientWidth / video.videoWidth, video.clientHeight / video.videoHeight);
            const contentW = video.videoWidth * scale;   // displayed picture width in px
            const contentH = video.videoHeight * scale;  // displayed picture height in px
            // Top-left of the real picture inside the element (the letterbox offset), expressed
            // in #camera-container coordinates (video.offsetLeft/Top), which is what the
            // absolutely-positioned guide's left/top are measured against.
            const contentLeft = video.offsetLeft + (video.clientWidth - contentW) / 2;
            const contentTop = video.offsetTop + (video.clientHeight - contentH) / 2;

            // Place the guide at the normalized rect, measured inside that picture area, then show it.
            guide.style.left = (contentLeft + driverGuideRect.x * contentW) + 'px';
            guide.style.top = (contentTop + driverGuideRect.y * contentH) + 'px';
            guide.style.width = (driverGuideRect.w * contentW) + 'px';
            guide.style.height = (driverGuideRect.h * contentH) + 'px';
            guide.style.display = 'block';
        }

        function buildOptimizedDriverImageData(source, sourceWidth, sourceHeight) {
            const scale = Math.min(1, driverImageMaxDimension / Math.max(sourceWidth, sourceHeight));
            const targetWidth = Math.max(1, Math.round(sourceWidth * scale));
            const targetHeight = Math.max(1, Math.round(sourceHeight * scale));
            const canvas = document.createElement('canvas');
            const ctx = canvas.getContext('2d');

            canvas.width = targetWidth;
            canvas.height = targetHeight;

            // The driver app only displays this as proof that a location was fulfilled
            // or cleaned. Sending the full camera file makes the AJAX upload and the
            // later drivers page reload heavy, so this keeps the same visible photo
            // but caps the pixel size before it ever leaves the phone/browser.
            ctx.imageSmoothingEnabled = true;
            ctx.imageSmoothingQuality = 'high';
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, targetWidth, targetHeight);
            ctx.drawImage(source, 0, 0, targetWidth, targetHeight);

            return canvas.toDataURL('image/jpeg', driverImageJpegQuality);
        }

        // Capture image from camera
        function captureImage() {
            const video = document.getElementById('camera-preview');

            // Check if camera stream exists and is active
            if (!cameraStream || !cameraStream.active || !video.srcObject) {
                $('#submission-message').html('<div class="alert alert-danger">Camera not available. Please allow camera access and try again.</div>');
                return;
            }

            const capturedImage = document.getElementById('captured-image');

            // Get video dimensions
            const videoWidth = video.videoWidth;
            const videoHeight = video.videoHeight;

            console.log('Video dimensions for capture:', videoWidth, 'x', videoHeight);

            // If video dimensions are zero, camera is not ready
            if (videoWidth === 0 || videoHeight === 0) {
                $('#submission-message').html('<div class="alert alert-danger">Camera not ready. Please try again.</div>');
                return;
            }

            console.log('Capturing optimized driver image from:', videoWidth, 'x', videoHeight);

            capturedImageData = buildOptimizedDriverImageData(video, videoWidth, videoHeight);

            // Verify that we have valid image data
            if (!capturedImageData || capturedImageData === 'data:,') {
                $('#submission-message').html('<div class="alert alert-danger">Failed to capture image. Please try again.</div>');
                return;
            }

            // Display captured image
            capturedImage.src = capturedImageData;
            capturedImage.style.display = 'block';
            video.style.display = 'none';

            // This still WAS framed with the on-screen guide, so remember the guide rect to send
            // with submit, and hide the live overlay (there is no live video to sit over now).
            capturedGuideRect = driverGuideRect;
            $('#camera-guide').hide();

            // Show retake button and enable submit
            $('#capture-btn').hide();
            $('#upload-btn').hide();
            $('#retake-btn').show();
            $('#submit-image').prop('disabled', false);
        }

        // Retake image
        function retakeImage() {
            resetCameraUI();
            startCamera();
        }

        // Handle file upload
        function handleFileUpload(file) {
            const uploadedImage = new Image();
            const objectUrl = URL.createObjectURL(file);

            uploadedImage.onload = function() {
                const capturedImage = document.getElementById('captured-image');
                const video = document.getElementById('camera-preview');

                URL.revokeObjectURL(objectUrl);

                if (!uploadedImage.naturalWidth || !uploadedImage.naturalHeight) {
                    $('#submission-message').html('<div class="alert alert-danger">Failed to read image file. Please try again.</div>');
                    return;
                }

                // Uploaded files can be much larger than camera captures. Drawing the
                // selected file into the same capped JPEG canvas makes manual uploads
                // follow the same fast path as photos taken inside this modal.
                capturedImageData = buildOptimizedDriverImageData(
                    uploadedImage,
                    uploadedImage.naturalWidth,
                    uploadedImage.naturalHeight
                );

                // Display uploaded image
                capturedImage.src = capturedImageData;
                capturedImage.style.display = 'block';
                video.style.display = 'none';

                // A gallery upload was NOT framed with our guide, so send no guide rect and hide
                // the overlay. The server treats a missing guide as "whole photo" (no inside/outside).
                capturedGuideRect = null;
                $('#camera-guide').hide();

                // Update UI buttons
                $('#capture-btn').hide();
                $('#upload-btn').hide();
                $('#retake-btn').show();
                $('#submit-image').prop('disabled', false);

                // Clear any previous messages
                $('#submission-message').html('');

                // Stop camera stream as we have an image
                stopCamera();
            };

            uploadedImage.onerror = function() {
                URL.revokeObjectURL(objectUrl);
                $('#submission-message').html('<div class="alert alert-danger">Error reading image file. Please try again.</div>');
            };

            uploadedImage.src = objectUrl;
        }

        // Reset camera UI to initial state
        function resetCameraUI() {
            $('#camera-preview').show();
            $('#captured-image').hide();
            $('#capture-btn').show().prop('disabled', true); // Start with capture button disabled until camera is ready
            $('#upload-btn').show();
            $('#retake-btn').hide();
            $('#submit-image').prop('disabled', true).html('<i class="fa-solid fa-paper-plane"></i> <span>Submit</span>');
            $('#submission-message').html('');
            $('#file-input').val(''); // Clear file input
            capturedImageData = null;
            // Forget any remembered guide rect and hide the overlay. On a retake the camera
            // restarts and the loadedmetadata binding re-shows the guide over the live picture.
            capturedGuideRect = null;
            $('#camera-guide').hide();
        }

        // Submit the captured image
        function submitImage() {
            if (!capturedImageData || capturedImageData === 'data:,') {
                $('#submission-message').html('<div class="alert alert-danger">No valid image captured. Please capture an image first.</div>');
                return;
            }

            const locationName = $('#location-input').val();
            const store_uuid = "{{ request()->route('uuid') }}";

            // Hide all buttons and show loading state IMMEDIATELY
            $('#capture-btn').hide();
            $('#upload-btn').hide();
            $('#retake-btn').hide();
            $('#submit-image').prop('disabled', true).html('<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Wait...');
            // Clear any previous submission messages
            $('#submission-message').html('');

            // Use a short timeout to allow the UI to update before the synchronous AJAX call
            setTimeout(function() {
                // Build the POST body. guide_rect rides along ONLY for live captures (where the
                // yellow guide was on screen); gallery uploads leave it off. jQuery serializes a
                // present object as guide_rect[x], guide_rect[y], guide_rect[w], guide_rect[h].
                const submitData = {
                    location: locationName,
                    image: capturedImageData,
                    action_type: $('#action_type').val(),
                    store_uuid: store_uuid,  // Changed from store_id to store_uuid for clarity
                    _token: $('meta[name="csrf-token"]').attr('content')
                };
                if (capturedGuideRect) {
                    submitData.guide_rect = capturedGuideRect;
                }

                // Send AJAX request
                $.ajax({
                    url: '/drivers',
                    type: 'POST',
                    data: submitData,
                    success: function(response) {
                        if($('#action_type').val() == 'fulfilled'){
                            // Disable the fulfilled button for this location
                            $('button.mark-fulfilled[data-location="' + locationName + '"]')
                                .addClass('fulfilled-btn-disabled')
                                .html('<i class="fa-solid fa-truck-fast"></i> Fulfilled');

                            // Change the accordion button color
                            $('button.accordion-button')
                                .filter(function() {
                                    return $(this).text().indexOf(locationName) !== -1;
                                })
                                .removeClass('bg-light')
                                .addClass('bg-success-subtle');

                            // Add the confirmation image to the location section
                            const accordionId = $('button.accordion-button')
                                .filter(function() {
                                    return $(this).text().indexOf(locationName) !== -1;
                                })
                                .attr('data-bs-target');

                            const accordionBody = $(accordionId).find('.accordion-body');

                            // Check if we already have a FULFILLMENT ATTACHED PHOTO section
                            if (accordionBody.find('h6:contains("FULFILLMENT ATTACHED PHOTO")').length === 0 && response.data && response.data.image_url) {
                                // The plain thumbnail, exactly as before. Driver pages add only this.
                                const thumbnailHtml = `<img src="${response.data.image_url}" loading="lazy" decoding="async" class="img-fluid img-thumbnail fulfillment-thumbnail" alt="FULFILLMENT ATTACHED PHOTO">`;
                                let photoHtml = thumbnailHtml;
                                @if(!empty($isAdminView))
                                // ADMIN-only (left OUT of the driver page source by the Blade condition):
                                // the upload response already carries the server-rendered "Processing"
                                // badge, so it is pinned on the photo's top-left corner the instant the
                                // upload finishes. No extra request is needed for it to appear.
                                if (driverIsAdminView && response.data.ai_badge_html) {
                                    photoHtml = `<div class="driver-photo-frame">${thumbnailHtml}${response.data.ai_badge_html}</div>`;
                                }
                                @endif

                                accordionBody.append(`
                                    <div class="row mt-3">
                                        <div class="col-12">
                                            <h6>FULFILLMENT ATTACHED PHOTO</h6>
                                            ${photoHtml}
                                        </div>
                                    </div>
                                `);

                                @if(!empty($isAdminView))
                                // Keep watching the new badge so "Processing" turns into the count as
                                // soon as the background scan finishes (ADMIN only; the poller is
                                // declared in the ADMIN-only script block below).
                                if (driverIsAdminView && response.data.ai_badge_html && typeof window.watchDriverAiBadge === 'function') {
                                    window.watchDriverAiBadge();
                                }
                                @endif
                            }

                            $('#submission-message').html('<div class="alert alert-success">Location marked as fulfilled successfully!</div>');
                        }
                        else if($('#action_type').val() == 'cleaned'){
                            // Disable the cleaned button for this location
                            $('button.mark-cleaned[data-location="' + locationName + '"]')
                                .addClass('cleaned-btn-disabled')
                                .removeClass('btn-danger')
                                .addClass('btn-success')
                                .html('<i class="fa-solid fa-broom"></i> Cleaned' + " " + new Date().toLocaleTimeString());

                            // Change the accordion button color
                            // $('button.accordion-button')
                            //     .filter(function() {
                            //         return $(this).text().indexOf(locationName) !== -1;
                            //     })
                            //     .removeClass('bg-danger')
                            //     .addClass('bg-light');
                            $('button.accordion-button')
                                .filter(function() {
                                    return $(this).text().indexOf(locationName) !== -1;
                                })
                                .find('.spinner-grow').remove();

                            // Add the confirmation image to the location section
                            const accordionId = $('button.accordion-button')
                                .filter(function() {
                                    return $(this).text().indexOf(locationName) !== -1;
                                })
                                .attr('data-bs-target');

                            const accordionBody = $(accordionId).find('.accordion-body');

                            // Check if we already have a CLEANING ATTACHED PHOTO section
                            if (accordionBody.find('h6:contains("CLEANING ATTACHED PHOTO")').length === 0 && response.data && response.data.image_url) {
                                accordionBody.append(`
                                    <div class="row mt-3">
                                        <div class="col-12">
                                            <h6>CLEANING ATTACHED PHOTO</h6>
                                            <img src="${response.data.image_url}" loading="lazy" decoding="async" class="img-fluid img-thumbnail cleaned-thumbnail" alt="CLEANING ATTACHED PHOTO">
                                        </div>
                                    </div>
                                `);
                            }

                            $('#submission-message').html('<div class="alert alert-success">Location marked as cleaned successfully!</div>');
                        }
                        else{
                            $('#submission-message').html('<div class="alert alert-danger">Invalid action type.</div>');
                        }

                        // Close modal after delay
                        setTimeout(function() {
                            $('#cameraModal').modal('hide');
                        }, 2000);
                    },
                    error: function(xhr) {
                        let errorMessage = 'An error occurred. Please try again.';
                        if (xhr.responseJSON && xhr.responseJSON.message) {
                            errorMessage = xhr.responseJSON.message;
                        }
                        // $('#submission-message').html('<div class="alert alert-danger">' + errorMessage + '</div>');
                        $('#submission-message').html('<div class="alert alert-danger">Error</div>');
                        // Re-enable buttons on error
                        $('#retake-btn').show();
                        $('#submit-image').prop('disabled', false).html('<i class="fa-solid fa-paper-plane"></i> Submit');
                    }
                });
            }, 50); // A small delay like 50ms should be enough
        }

        document.addEventListener('DOMContentLoaded', function() {
            initMap();
            initCamera();
            // Restore accordion state after DOM is fully loaded
            restoreAccordionState();
        });
    </script>

    {{-- AI details rendering is ADMIN-only, so the whole script is wrapped in @if and left out
         entirely on driver (store-uuid) pages, where #driverAiModal and the badges don't exist.
         pauseReloadTimer/startReloadTimer are global function declarations from the script above,
         so they are reachable here even though this is a separate script tag. --}}
    @if(!empty($isAdminView))
    <script>
        // The most bowls a fridge can hold; more than this is flagged as over capacity.
        const driverAiFridgeCapacity = @json((int) config('driver_ai.fridge_capacity'));

        // Show the original photo, then fill the tables and footer from the scan payload.
        // Everything that comes from the scan is written with .text() (never .html()), so
        // detection/product strings can never inject markup.
        function renderDriverAiDetails(ai, imageUrl) {
            const result = (ai && ai.result) ? ai.result : {};
            const boxes = result.boxes || {};
            // Headline count: kraft bowls found inside the guide (0 when absent).
            const boxTotal = (boxes.total != null) ? boxes.total : 0;
            // Did the driver frame a border? Prefer the stored rect, fall back to the echoed one.
            const hasGuide = !!(ai.guide_rect || result.guide_rect);

            // --- Summary line ---------------------------------------------------------------
            // done -> how many kraft bowls were counted (inside the border, or whole photo when
            // there was no border), plus an over-capacity note above the fridge limit; failed/skipped -> the status message; anything else
            // (pending / no result yet) -> a gentle "still checking" note (the page auto-reloads).
            let summary = '';
            if (ai.status === 'done') {
                summary = hasGuide
                    ? 'Counted ' + boxTotal + ' kraft bowls inside the border.'
                    : 'Counted ' + boxTotal + ' kraft bowls in the whole photo (no border was used).';
                // Over capacity: more bowls than the fridge holds means it was overstocked.
                if (boxTotal > driverAiFridgeCapacity) {
                    summary += ' Over capacity: this fridge holds at most ' + driverAiFridgeCapacity + ' bowls.';
                }
            } else if (ai.status === 'failed') {
                summary = 'Scan failed: ' + (result.message || 'unknown error');
            } else if (ai.status === 'skipped') {
                summary = 'AI scan is turned off for this photo.';
            } else {
                summary = (result.message) ? result.message : 'Still checking — this page refreshes automatically.';
            }
            $('#driver-ai-summary').text(summary);

            // --- Kraft bowls table (count + per-label breakdown) ----------------------------
            // Headline count line.
            $('#driver-ai-box-total').text(boxTotal);
            // Group the kraft boxes INSIDE the guide by their read label (product name, else the
            // raw sticker text). Boxes with neither are grouped under "Label not readable".
            const labelCounts = {};
            // The Kaggle GPU counter never reads sticker labels, so track whether ANY
            // inside-guide bowl actually carried a product/label. When none did, the whole
            // per-label table is hidden below (it would only ever say "Label not readable").
            let hasReadableLabel = false;
            (Array.isArray(result.detections) ? result.detections : []).forEach(function(d) {
                if (d.class !== 'kraft_box' || !d.inside_guide) {
                    return;
                }
                const readable = d.product || d.label_text;
                if (readable) {
                    hasReadableLabel = true;
                }
                const label = readable || 'Label not readable';
                labelCounts[label] = (labelCounts[label] || 0) + 1;
            });
            // Render one row per label, highest count first.
            const $boxRows = $('#driver-ai-boxes').empty();
            Object.keys(labelCounts).sort(function(a, b) { return labelCounts[b] - labelCounts[a]; })
                .forEach(function(label) {
                    const $tr = $('<tr></tr>');
                    $tr.append($('<td></td>').text(label));
                    $tr.append($('<td class="text-end"></td>').text(labelCounts[label]));
                    $boxRows.append($tr);
                });
            // Show the per-label table only when at least one label was read; otherwise hide it,
            // since every row would just read "Label not readable" (GPU counter does no OCR).
            $('#driver-ai-label-table').toggle(hasReadableLabel);

            // --- Footer: model + timing -----------------------------------------------------
            const model = result.model || {};
            const parts = [];
            if (model.name) { parts.push(model.name + (model.version ? (' v' + model.version) : '')); }
            if (result.duration_ms != null) { parts.push(Math.round(result.duration_ms) + ' ms'); }
            if (ai.checked_at) { parts.push('at ' + ai.checked_at); }
            $('#driver-ai-model-info').text(parts.join(' · '));

            // --- Photo: the original image only, with no boxes or labels drawn on it ---------
            $('#driver-ai-photo').attr('src', imageUrl || '');
        }

        // Clicking any AI badge opens the details modal for that fulfillment row. Delegated
        // because the badges live inside accordions built on page load. The badge carries its
        // scan payload in data-ai (jQuery .data() auto-parses the JSON object) and the thumbnail
        // URL in data-image. We guard against a string value just in case parsing was skipped.
        $(document).on('click', '.driver-ai-badge', function() {
            let ai = $(this).data('ai');
            if (typeof ai === 'string') {
                try { ai = JSON.parse(ai); } catch (e) { ai = {}; }
            }
            renderDriverAiDetails(ai || {}, $(this).data('image'));
            $('#driverAiModal').modal('show');
        });

        // Clicking the fulfillment PHOTO opens the same details window as its AI badge.
        // The photo and its badge always sit together inside one .driver-photo-frame (both on
        // page load and right after an upload), so we simply "click" that frame's badge for the
        // admin. That reuses the badge handler just above: one code path, no copied modal logic,
        // and the window always shows the badge's latest data (the live poller swaps the badge
        // when "Processing" turns into a count). A photo with no AI badge (an old, never-scanned
        // upload) finds no badge to click, so nothing happens. Delegated on document because
        // photos are added on page load and after uploads.
        $(document).on('click', '.driver-photo-frame .fulfillment-thumbnail', function() {
            $(this).closest('.driver-photo-frame').find('.driver-ai-badge').first().trigger('click');
        });

        // Match the camera modal: stop the 60s page auto-reload while the details modal is open,
        // and resume it when the modal closes, so the admin isn't interrupted mid-read.
        $('#driverAiModal').on('show.bs.modal', function() { pauseReloadTimer(); });
        $('#driverAiModal').on('hidden.bs.modal', function() { startReloadTimer(); });

        // ----------------------------------------------------------------------------------
        // Live "Processing" -> count badge poller (ADMIN only)
        // ----------------------------------------------------------------------------------
        // A fresh upload shows a grey "Processing" badge while the background scan runs. Instead
        // of waiting for the 60s full-page reload, we poll a tiny endpoint for only the badges
        // that are still pending and swap each one in place the moment its count is ready.

        // How often to poll while any badge is still pending (milliseconds, from config).
        const driverAiPollMs = @json((int) config('driver_ai.status_poll_seconds')) * 1000;
        // Guard flags: never fire two requests at once, and keep at most one timer scheduled.
        let driverAiPollInFlight = false;
        let driverAiPollTimer = null;

        // Collect the ids of every badge still showing "Processing" on the page right now.
        function collectPendingAiIds() {
            const ids = [];
            $('.driver-ai-badge-wrap[data-ai-status="pending"]').each(function() {
                const id = $(this).data('fulfillment-id');
                if (id) {
                    ids.push(id);
                }
            });
            return ids;
        }

        // Ask the server for fresh badge HTML for the still-pending ids and swap each one in
        // place. Reschedules itself while any badge is still pending; stops when none remain.
        function pollDriverAiStatuses() {
            // Clear any scheduled run first so timers can never stack up.
            if (driverAiPollTimer) {
                clearTimeout(driverAiPollTimer);
                driverAiPollTimer = null;
            }

            const ids = collectPendingAiIds();
            // Nothing left to watch -> stop polling entirely.
            if (ids.length === 0) {
                return;
            }

            // Never overlap requests. The in-flight request reschedules itself on finish, so a
            // call that arrives now (for example a brand-new upload) is picked up next tick.
            if (driverAiPollInFlight) {
                return;
            }
            driverAiPollInFlight = true;

            $.ajax({
                url: '/drivers/ADMIN/ai-status',
                type: 'GET',
                data: { ids: ids.join(',') },
                success: function(response) {
                    const data = (response && response.data) ? response.data : {};
                    // Replace each returned badge wrapper with its freshly rendered HTML. The new
                    // wrapper carries the updated data-ai-status, so a finished badge drops out of
                    // the next pending sweep automatically.
                    Object.keys(data).forEach(function(id) {
                        const entry = data[id];
                        if (entry && entry.html) {
                            $('.driver-ai-badge-wrap[data-fulfillment-id="' + id + '"]').replaceWith(entry.html);
                        }
                    });
                    // An id the server did not return has no AI scan at all (for example the
                    // snapshot step failed during upload, or the row is gone). Drop its empty
                    // "pending" wrapper so the page does not keep polling for it forever.
                    ids.forEach(function(id) {
                        if (!data[String(id)]) {
                            $('.driver-ai-badge-wrap[data-fulfillment-id="' + id + '"][data-ai-status="pending"]').remove();
                        }
                    });
                },
                complete: function() {
                    // Runs on both success AND error. On a network error nothing was replaced, so
                    // those badges stay pending and we simply retry on the next tick.
                    driverAiPollInFlight = false;
                    if (collectPendingAiIds().length > 0) {
                        driverAiPollTimer = setTimeout(pollDriverAiStatuses, driverAiPollMs);
                    }
                }
            });
        }

        // The fulfilled-upload handler (main script) calls this to start watching a brand-new
        // badge straight away, so "Processing" appears without waiting for the next tick.
        window.watchDriverAiBadge = function() {
            pollDriverAiStatuses();
        };

        // On page load, start polling if anything is already pending (for example a scan that
        // started a few seconds ago and hasn't finished yet).
        if (collectPendingAiIds().length > 0) {
            pollDriverAiStatuses();
        }
    </script>
    @endif
@endsection
