<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/LanguageController.php
 * Feature: Language
 * Purpose: Saves the signed-in user's interface language from the account menu.
 */

namespace App\Http\Controllers;

use App\Support\Language;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class LanguageController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'locale' => ['required', 'string', Rule::in(array_keys(Language::LANGUAGES))],
        ]);

        $user = $request->user();
        $user->locale = $data['locale'];
        $user->save();
        $request->session()->put('locale', $data['locale']);

        return back();
    }
}
