{{--
    AppBridge v4 App Nav Component
    This creates a left-side navigation menu (desktop) or dropdown (mobile)
    Include this partial in your content section: @include('partials.app_nav')
--}}

<s-app-nav>
    {{-- Home route - Location Order Overview --}}
    <s-link href="/orders" rel="home">Location Order Overview</s-link>

    {{-- Main navigation links --}}
    <s-link href="/location_products">Location Products</s-link>
    <s-link href="/stores">Location Stores</s-link>
    <s-link href="/locations_revenue">Locations Revenue</s-link>
    <s-link href="/locations_text">Location Settings</s-link>
    {{-- Named "Admin Tech" (not "Tech Admin") so it lines up with Admin Kitchen / Admin Drivers below. Keep the same label in app_page_actions. --}}
    <s-link href="/tech/admin">Admin Tech</s-link>
    <s-link href="/kitchen/ADMIN?menu=1">Admin Kitchen</s-link>
    <s-link href="/drivers/ADMIN?menu=1">Admin Drivers</s-link>
    {{-- Temporarily hidden --}}
    {{-- <s-link href="/home_delivery">Home Delivery Overview</s-link> --}}
    <s-link href="/order_details_for_rpi/ADMIN?menu=1">Admin RPI</s-link>
    {{-- General settings that belong to no single location (e.g. the Bestellen page info box). Last, like a usual app Settings entry. Keep the same label in app_page_actions. --}}
    <s-link href="/personal_notepad">Settings</s-link>
</s-app-nav>
