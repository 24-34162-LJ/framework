<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Controllers/CurrencyController.php
 * Feature: Display currency
 * Purpose: Saves the signed-in user's display currency from the account menu.
 */

namespace App\Http\Controllers;

use App\Services\ExchangeRates;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class CurrencyController extends Controller
{
    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'currency' => ['required', 'string', Rule::in(array_keys(ExchangeRates::CURRENCIES))],
        ]);

        $user = $request->user();
        $user->display_currency = $data['currency'];
        $user->save();

        if ($data['currency'] !== 'PHP' && app(ExchangeRates::class)->rate($data['currency']) === null) {
            return back()->with('error', __('Exchange rates are not available right now, so amounts are shown in PHP.'));
        }

        return back();
    }
}
