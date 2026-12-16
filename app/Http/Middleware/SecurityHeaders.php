<?php

/*
 * FILE PURPOSE
 * File   : app/Http/Middleware/SecurityHeaders.php
 * Feature: Security
 * Purpose: Adds browser security headers to every response (no framing by other sites, no MIME
 *          sniffing, limited referrer, HSTS on HTTPS), stops signed-in pages being cached and hides the PHP version header.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeaders
{
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (function_exists('header_remove') && ! headers_sent()) {
            header_remove('X-Powered-By');
        }
        $response->headers->remove('X-Powered-By');

        $headers = [
            // Only our own pages may put AstraTrack in a frame (stops clickjacking).
            'X-Frame-Options' => 'SAMEORIGIN',
            // No plugins (<object>/<embed>) and no <base> tag pointing elsewhere: blocks two common
            // XSS escalation tricks without touching the CDN scripts, fonts and maps the pages load.
            'Content-Security-Policy' => "frame-ancestors 'self'; object-src 'none'; base-uri 'self'",
            'X-Content-Type-Options' => 'nosniff',
            'Referrer-Policy' => 'strict-origin-when-cross-origin',
        ];
        if ($request->isSecure()) {
            $headers['Strict-Transport-Security'] = 'max-age=31536000; includeSubDomains';
        }
        foreach ($headers as $name => $value) {
            if (! $response->headers->has($name)) {
                $response->headers->set($name, $value);
            }
        }

        // Signed-in pages must not be kept by the browser, so Back after logout asks the server again.
        if ($request->user() && str_starts_with((string) $response->headers->get('Content-Type'), 'text/html')) {
            $response->headers->set('Cache-Control', 'no-store, private');
        }

        return $response;
    }
}
