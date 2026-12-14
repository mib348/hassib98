@extends('shopify-app::layouts.default')

{{--
    SETTINGS PAGE (menu entry "Settings")
    General app settings that belong to no single location live here.
    Shown by PersonalNotepadController::index (URL /personal_notepad), because every setting on
    this page is one key -> text row in the personal_notepad table, saved through that same
    controller's store() (route personal_notepad.store).
    The Bestellen page info box moved here from Location Settings (client request 2026-12-13):
    it is a message for all customers, not a setting of one location.
--}}

@section('content')
{{-- AppBridge v4 App Nav - Global Navigation Menu --}}
@include('partials.app_nav')

{{-- AppBridge v4 Title Bar using s-page web component --}}
<s-page heading="Settings">
    @include('partials.app_page_actions', ['primaryAction' => ['label' => 'Location Order Overview', 'path' => '/orders']])
</s-page>

<div class="container-fluid p-2">
    <div class="row">
        <div class="col-md-12">
            {{--
                BESTELLEN PAGE INFO BOX
                A message for customers that the admin can switch on/off. When it is on, the storefront
                "wo willst du bestellen?" page (where the customer picks a location) shows it under the
                heading and above the location dropdown, e.g. "Today there is no immediate inventory"
                or "All drivers are delayed today".
                Saved through the existing personal_notepad.store route as two key -> text rows
                (see App\Models\PersonalNotepad::BESTELLEN_INFO_BOX and BESTELLEN_INFO_BOX_ACTIVE).
            --}}
            <form id="bestellen_info_box_form" class="card mb-3">
                <div class="card-body">
                    <div class="admin-help-row">
                        <span class="fw-semibold">Bestellen Page Info Box</span>
                        @include('partials.admin_help_tooltip', ['text' => 'A message for your customers on the storefront "wo willst du bestellen?" page. When switched on, it is shown under the heading and above the location dropdown. Type the message, switch it on or off, then press Save Info Box.'])
                    </div>
                    <div class="form-check form-switch mb-2">
                        <input class="form-check-input" type="checkbox" value="Y" id="bestellen_info_box_active" @checked($arrBestellenInfoBox['active'])>
                        <label class="form-check-label admin-help-label" for="bestellen_info_box_active">
                            Show info box to customers
                            @include('partials.admin_help_tooltip', ['text' => 'On: customers see the message on the location choice page. Off: the message is hidden but stays saved here, so you can switch it on again later.'])
                        </label>
                    </div>
                    <textarea id="bestellen_info_box" rows="3" class="form-control mb-2" placeholder="e.g. Today all drivers are delayed by about 30 minutes.">{{ $arrBestellenInfoBox['text'] }}</textarea>
                    <button type="button" class="btn btn-primary w-100 w-md-auto" id="bestellen_info_box_save_btn">Save Info Box</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@section('scripts')
    @parent
    @include('partials.app_navigation')

    {{-- SweetAlert2 (same CDN build used on the Quick Set and Location Settings pages) for the Save result popup --}}
    <script src="https://cdn.jsdelivr.net/npm/sweetalert2@11"></script>

    <script type="text/javascript">
        $(function(){
              // Handle save of the Bestellen page info box (customer message above the location dropdown on the storefront).
              // It reuses the existing personal_notepad.store route (a key -> text upsert) twice:
              //   1) BESTELLEN_INFO_BOX        = the message text
              //   2) BESTELLEN_INFO_BOX_ACTIVE = 'Y' (switch on) or 'N' (switch off)
              // The text is saved FIRST and the switch only after it, so a failed text save never switches
              // the box on with an old message. Popups use Swal because phone webviews hide native alert().
              $(document).on('click', '#bestellen_info_box_save_btn', function(e){
                var $btn = $(this);
                var isActive = $('#bestellen_info_box_active').is(':checked');
                var strInfoText = $.trim($('#bestellen_info_box').val());

                // A switched-on box with no text would show customers nothing, so ask for the text first.
                if(isActive && strInfoText === ''){
                    Swal.fire({
                        icon: 'warning',
                        title: 'Info text missing',
                        text: 'Please type the message for your customers before switching the info box on.',
                        confirmButtonText: 'Close'
                    });
                    return;
                }

                // Lock the button while saving (also stops a double tap from saving twice).
                $btn.prop('disabled', true).text('Saving...');

                // One key -> text upsert, the same request the Personal Notepad save sends.
                function saveInfoBoxNote(strKey, strNote){
                    return $.ajax({
                        url:"{{ route('personal_notepad.store') }}",
                        type:"POST",
                        data: {"_token": "{{ csrf_token() }}", "personal_notepad_key": strKey, "personal_notepad": strNote},
                        cache:false,
                        dataType:"json"
                    });
                }

                saveInfoBoxNote("{{ \App\Models\PersonalNotepad::BESTELLEN_INFO_BOX }}", strInfoText)
                    .then(function(){
                        return saveInfoBoxNote("{{ \App\Models\PersonalNotepad::BESTELLEN_INFO_BOX_ACTIVE }}", isActive ? 'Y' : 'N');
                    })
                    .done(function(){
                        Swal.fire({
                            icon: 'success',
                            title: 'Saved',
                            text: isActive ? 'The info box is now shown on the Bestellen page.' : 'The info box is switched off. Customers no longer see it.',
                            confirmButtonText: 'Close'
                        });
                    })
                    .fail(function(request){
                        // getAjaxErrorMessage (from partials.app_navigation) pulls the server's reason out of the response.
                        Swal.fire({
                            icon: 'error',
                            title: 'Unable to save',
                            text: 'Error saving the info box: ' + getAjaxErrorMessage(request, 'Unknown error'),
                            confirmButtonText: 'Close'
                        });
                    })
                    .always(function(){
                        // Runs after success or error: unlock the button and restore its label.
                        $btn.prop('disabled', false).text('Save Info Box');
                    });
              });
        });
    </script>
@endsection
