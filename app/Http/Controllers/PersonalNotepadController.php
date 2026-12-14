<?php

namespace App\Http\Controllers;

use App\Models\PersonalNotepad;
use Illuminate\Http\Request;

class PersonalNotepadController extends Controller
{
    /**
     * Settings page (menu entry "Settings", URL /personal_notepad).
     *
     * General app settings that belong to no single location are shown here. Each one is a
     * key -> text row in the personal_notepad table and is saved through store() below, so
     * this page only reads the current values to fill in its form.
     * Right now that is the Bestellen page info box (the customer message above the storefront
     * location dropdown): it moved here from Location Settings (client request 2026-12-13)
     * because it is not a setting of one location.
     */
    public function index()
    {
        // ['active' => true/false, 'text' => '...'] so the switch and the textarea show what is saved now.
        $arrBestellenInfoBox = PersonalNotepad::getBestellenInfoBox();

        return view('settings', ['arrBestellenInfoBox' => $arrBestellenInfoBox]);
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        $arrPersonalNotepad = PersonalNotepad::updateOrCreate(
            ['key' => $request->input('personal_notepad_key')],
            ['note' => $request->input('personal_notepad')]
        );

        return $arrPersonalNotepad;
    }

    /**
     * Display the specified resource.
     */
    public function show(PersonalNotepad $personalNotepad)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(PersonalNotepad $personalNotepad)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, PersonalNotepad $personalNotepad)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(PersonalNotepad $personalNotepad)
    {
        //
    }
}
