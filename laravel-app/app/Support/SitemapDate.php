<?php

namespace App\Support;

use Illuminate\Support\Carbon;

/** A post's last change (post_modified_gmt) as the sitemap's lastmod. */
class SitemapDate
{
    public static function of(?string $gmt): ?string
    {
        // Old WordPress rows may have no date (0000-00-00).
        return ! $gmt || str_starts_with($gmt, '0000') ? null : Carbon::parse($gmt, 'UTC')->toIso8601String();
    }
}
