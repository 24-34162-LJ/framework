<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Middleware/SetLocale.php
 * Feature: Language
 * Purpose: Uses the signed-in user's chosen language for the page (or the one picked before signing in).
 *          Dates follow the same language.
 */

namespace App\Http\Middleware;

use App\Support\Language;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SetLocale
{
    public function handle(Request $request, Closure $next): Response
    {
        $code = $request->user()?->locale ?? ($request->hasSession() ? $request->session()->get('locale') : null);
        if (Language::valid($code)) {
            app()->setLocale($code);
            Carbon::setLocale($code);
        }

        return $next($request);
    }
}
