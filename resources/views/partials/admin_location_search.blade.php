{{--
    ADMIN LOCATION SEARCH BAR
    =========================
    A small "Search location" box for the three ADMIN pages only:
      - /drivers/ADMIN   (drivers.blade.php, only when $isAdminView)
      - /kitchen/ADMIN   (kitchen.blade.php, only when $title == 'ADMIN')
      - /tech/admin      (tech_admin.blade.php, admin-only page)
    The per-store staff pages (/drivers/{uuid}, /kitchen/{uuid}) never include this file,
    so drivers and kitchen staff do not see it.

    HOW IT WORKS (everything happens in the browser, nothing is sent to the server):
      1. The admin types part of a location name, e.g. "garbe".
      2. Every element on the page marked with  data-admin-location-search-item  and
         data-location-name="<the location's name>"  is hidden unless its name contains
         the typed text. Upper/lower case and accents are ignored, so "muhlen" also
         finds "Mühlenkamp".
      3. Every element marked with  data-admin-location-search-group  (e.g. a store
         heading + its list of locations on the drivers page) is hidden when none of
         the locations inside it are still visible, so no empty store headings remain.
      4. If nothing matches, a "No locations match your search." line appears.
      5. Tech Admin builds its table rows in JavaScript every 15 seconds, so it does not
         use the data-attributes; it calls  window.adminLocationSearch.matches(name)
         itself while drawing rows, and re-draws when the box changes.

    WHY THE TEXT IS REMEMBERED:
      Drivers and Kitchen reload themselves every 60 seconds. Without memory the search
      would be wiped every minute. The text is kept in sessionStorage (this browser tab
      only, gone when the tab is closed), with one separate entry per page, so a search
      on Drivers does not filter Kitchen or Tech.

    OPTIONAL PARAMETER:
      $class - CSS classes for the outer wrapper, so each page can size/place the box
               to fit its own layout (e.g. Bootstrap column classes).
--}}
@php
    $class = trim((string) ($class ?? ''));
@endphp

<div class="{{ $class }}">
    <label for="admin-location-search" class="form-label fw-bold">Search location</label>
    {{-- type="search" gives phones a "search" keyboard; the Clear button empties the box
         in one tap (some phone browsers do not show their own clear "x"). --}}
    <div class="input-group">
        <input id="admin-location-search" type="search" class="form-control" placeholder="Type a location name" autocomplete="off" aria-describedby="admin-location-search-empty">
        <button type="button" class="btn btn-outline-secondary" id="admin-location-search-clear">Clear</button>
    </div>
    {{-- Shown by the script below only when locations exist on the page but none match. --}}
    <div id="admin-location-search-empty" class="text-muted small mt-2" role="status" hidden>No locations match your search.</div>
</div>

{{-- Plain JavaScript (no jQuery): the Kitchen page does not load jQuery. --}}
<script>
    (function () {
        var input = document.getElementById('admin-location-search');
        var clearButton = document.getElementById('admin-location-search-clear');
        var emptyMessage = document.getElementById('admin-location-search-empty');
        // One remembered search per admin page, e.g. "adminLocationSearch:/kitchen/ADMIN".
        var storageKey = 'adminLocationSearch:' + window.location.pathname;

        // Turn any text into a simple comparable form:
        // "  Mühlenkamp " -> "muhlenkamp" (accents removed, lower case, no outer spaces).
        function normalize(value) {
            return String(value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase().trim();
        }

        // sessionStorage can be blocked (private mode, strict iframe settings). The
        // search must still work then, it just will not be remembered across reloads.
        function readSavedSearch() {
            try {
                return window.sessionStorage.getItem(storageKey) || '';
            } catch (error) {
                return '';
            }
        }

        function saveSearch(value) {
            try {
                if (value) {
                    window.sessionStorage.setItem(storageKey, value);
                } else {
                    window.sessionStorage.removeItem(storageKey);
                }
            } catch (error) {
                // Not remembered; the filter itself still works.
            }
        }

        // Shared helpers, also used by Tech Admin's own row drawing code.
        window.adminLocationSearch = {
            // The cleaned-up search text ('' when the box is empty).
            term: function () {
                return normalize(input.value);
            },
            // true when the location should be shown: empty box = show everything,
            // otherwise the location name must contain the search text.
            matches: function (locationName) {
                var term = this.term();

                return term === '' || normalize(locationName).indexOf(term) !== -1;
            }
        };

        // Show/hide the server-rendered location blocks (Drivers and Kitchen).
        // The "hidden" attribute is used because Bootstrap forces [hidden] to
        // display:none, whatever display the element normally has.
        function applySearchToPage() {
            var items = document.querySelectorAll('[data-admin-location-search-item]');
            var visibleCount = 0;

            items.forEach(function (item) {
                var isMatch = window.adminLocationSearch.matches(item.getAttribute('data-location-name'));
                item.hidden = !isMatch;
                if (isMatch) {
                    visibleCount++;
                }
            });

            // Hide a whole group (store heading + its locations) when it has no visible location left.
            document.querySelectorAll('[data-admin-location-search-group]').forEach(function (group) {
                group.hidden = !group.querySelector('[data-admin-location-search-item]:not([hidden])');
            });

            // Only claim "no match" when there ARE locations on the page and the search hid them all.
            emptyMessage.hidden = !(items.length > 0 && visibleCount === 0);
        }

        // Every keystroke: remember the text and re-filter immediately.
        input.addEventListener('input', function () {
            saveSearch(input.value.trim());
            applySearchToPage();
        });

        // Clear: empty the box, then fire a normal "input" event so every listener
        // (this file AND Tech Admin's table) reacts exactly as if the user had deleted the text.
        clearButton.addEventListener('click', function () {
            input.value = '';
            input.dispatchEvent(new Event('input', { bubbles: true }));
            input.focus();
        });

        // Put the remembered search back in the box straight away (Tech Admin reads it
        // when it draws its first rows), and filter the page once all of it has loaded.
        // This listener is registered here, before the page's own scripts, so the filter
        // runs BEFORE the Drivers page restores its scroll position after the 60s reload.
        input.value = readSavedSearch();
        document.addEventListener('DOMContentLoaded', applySearchToPage);
    })();
</script>
