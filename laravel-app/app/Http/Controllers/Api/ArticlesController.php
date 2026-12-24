<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Articles;
use App\Services\Comments;
use App\Support\Lang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/** News and the blog: the same API over two WordPress post types. */
abstract class ArticlesController extends Controller
{
    use SavesComments;

    private const CACHE_MINUTES = 10;

    /** Cache key prefix. */
    protected const NAME = '';

    public function __construct(protected Articles $articles) {}

    // GET ?limit=7
    public function index(Request $request): JsonResponse
    {
        $limit = (int) ($request->validate(['limit' => 'integer|min:1|max:200'])['limit'] ?? 7);

        return $this->cached(static::NAME.":latest:$limit", fn () => $this->articles->getLatest($limit));
    }

    // GET /slugs
    public function slugs(): JsonResponse
    {
        return $this->cached(static::NAME.':slugs', fn () => $this->articles->getSlugs());
    }

    // GET /sitemap: [{slug, modified}]
    public function sitemap(): JsonResponse
    {
        return $this->cached(static::NAME.':sitemap', fn () => $this->articles->getSitemap());
    }

    // GET /{slug}
    public function show(string $slug): JsonResponse
    {
        $item = Cache::remember(Lang::key(static::NAME.":slug:$slug"), now()->addMinutes(self::CACHE_MINUTES), fn () => $this->articles->getBySlug($slug));
        abort_if(! $item, 404, 'Not found');

        return response()->json(['data' => $item]);
    }

    // POST …/{slug}/comments: a review {name, text} or a reply {text, parent} (SavesComments).
    public function comment(Request $request, string $slug): JsonResponse
    {
        return $this->saveComment($request, $this->articles->getId($slug), 'Not found');
    }

    private function cached(string $key, callable $load): JsonResponse
    {
        return response()->json(['data' => Cache::remember(Lang::key($key), now()->addMinutes(self::CACHE_MINUTES), $load)]);
    }
}
