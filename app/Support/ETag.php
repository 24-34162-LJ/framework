<?php

/*
 * FILE PURPOSE
 * File   : app/Support/ETag.php
 * Feature: Live updates
 * Purpose: Does the browser already have this version? Compares If-None-Match with our version
 *          the way web servers and proxies may have rewritten the tag: weak (W/"…"), with a
 *          compression suffix (Apache mod_deflate adds "-gzip", others "-br"/"-deflate"), or
 *          as one of several tags. Without this, hosting quietly turns every 304 into a full 200.
 */

namespace App\Support;

use Illuminate\Http\Request;

class ETag
{
    public static function matches(Request $request, string $version): bool
    {
        $header = (string) $request->header('If-None-Match', '');
        if ($header === '') {
            return false;
        }
        foreach (explode(',', $header) as $tag) {
            $tag = trim($tag);
            if ($tag === '*') {
                return true;
            }
            $tag = preg_replace('/^W\//', '', $tag);
            $tag = trim((string) $tag, '"');
            $tag = preg_replace('/-(gzip|br|deflate|zstd)$/', '', (string) $tag);
            if (hash_equals($version, (string) $tag)) {
                return true;
            }
        }

        return false;
    }
}
