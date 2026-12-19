<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * WordPress builds its addresses (Yoast's og:image, pictures and links of the texts) on its own
 * host, wp.foodies.academy, which is closed to search engines. The site serves the same pictures
 * and pages itself, so the API answers with its addresses. Done on the answer, not in the
 * services: it covers every field, including what is already cached.
 */
class PublicSiteUrls
{
    // Slashes are escaped in JSON ("https:\/\/…"). The admin, log-in and REST API exist only in WordPress.
    private const WORDPRESS = '~https?:(\\\\?/\\\\?/)wp\.(?:dev\.)?foodies\.academy\b(?!\\\\?/wp-(?:admin|login|json))~i';

    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);
        if ($response instanceof JsonResponse) {
            $response->setContent(preg_replace(self::WORDPRESS, 'https:$1foodies.academy', $response->getContent()));
        }

        return $response;
    }
}
