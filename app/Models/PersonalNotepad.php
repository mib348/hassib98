<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class PersonalNotepad extends Model
{
    use HasFactory;
    protected $table = 'personal_notepad';
    protected $guarded = [];

    /**
     * "Bestellen" page info box (the storefront page where the customer picks a location).
     *
     * This table is a simple key -> text store (one row per key, saved through the existing
     * personal_notepad.store route). The info box uses two rows of it:
     *   - BESTELLEN_INFO_BOX        = the message the admin typed (shown to customers)
     *   - BESTELLEN_INFO_BOX_ACTIVE = 'Y' when the box should be shown, 'N' when it is switched off
     * Keeping the switch separate lets the admin turn the box off without losing the text.
     */
    const BESTELLEN_INFO_BOX = 'BESTELLEN_INFO_BOX';

    const BESTELLEN_INFO_BOX_ACTIVE = 'BESTELLEN_INFO_BOX_ACTIVE';

    /**
     * "Exclude" switches of the Location Products Quick Set page, one row per location:
     *   - key  = this prefix + the location's id, e.g. 'QUICK_SET_EXCLUDE_LOCATION_12'
     *   - note = 'Y' when Exclude is on (Delete All skips the location), 'N' when it was switched off again
     * A location whose switch was never touched has no row here, which means "off".
     */
    const QUICK_SET_EXCLUDE_LOCATION = 'QUICK_SET_EXCLUDE_LOCATION_';

    /**
     * Read the Bestellen page info box settings with one query.
     *
     * Used by both the admin Locations page (to fill the form) and the public
     * getLocationsList API (to send the box to the storefront), so the keys
     * and the 'Y' rule live in one place only.
     *
     * @return array{active: bool, text: string} active = switch is on, text = saved message ('' if none)
     */
    public static function getBestellenInfoBox(): array
    {
        // pluck('note', 'key') gives ['BESTELLEN_INFO_BOX' => '...', 'BESTELLEN_INFO_BOX_ACTIVE' => 'Y'];
        // a key that was never saved is simply missing, so it falls back to "off" / "empty" below.
        $arrNotes = self::whereIn('key', [self::BESTELLEN_INFO_BOX, self::BESTELLEN_INFO_BOX_ACTIVE])->pluck('note', 'key');

        return [
            'active' => ($arrNotes[self::BESTELLEN_INFO_BOX_ACTIVE] ?? 'N') === 'Y',
            'text' => (string) ($arrNotes[self::BESTELLEN_INFO_BOX] ?? ''),
        ];
    }

    /**
     * Ids of all locations whose Quick Set "Exclude" switch is on.
     *
     * Used for drawing the switches AND for leaving these locations out of Delete All, so what
     * the page shows and what is really protected always come from the same place.
     *
     * @return int[] e.g. [12, 57]
     */
    public static function getQuickSetExcludedLocationIds(): array
    {
        return self::where('key', 'like', self::QUICK_SET_EXCLUDE_LOCATION.'%')
            ->where('note', 'Y')
            ->pluck('key')
            // 'QUICK_SET_EXCLUDE_LOCATION_12' -> 12
            ->map(fn ($key) => (int) Str::after($key, self::QUICK_SET_EXCLUDE_LOCATION))
            ->all();
    }
}
