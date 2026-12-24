<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Comments;
use App\Services\Videos;
use App\Support\Lang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class VideosController extends Controller
{
    use SavesComments;

    private const CACHE_MINUTES = 10;

    public function __construct(private Videos $videos) {}

    // GET /api/videos?page=N&per_page=24 → {videos, total, page, pages}, newest first
    public function index(Request $request): JsonResponse
    {
        $data = $request->validate(['page' => 'integer|min:1', 'per_page' => 'integer|min:1|max:50']);
        $page = (int) ($data['page'] ?? 1);
        $perPage = (int) ($data['per_page'] ?? 24);

        return response()->json(['data' => Cache::remember(Lang::key("videos:page:$page:$perPage"), now()->addMinutes(self::CACHE_MINUTES),
            fn () => $this->videos->getPage($page, $perPage))]);
    }

    // GET /api/videos/slugs
    public function slugs(): JsonResponse
    {
        return response()->json(['data' => Cache::remember(Lang::key('videos:slugs'), now()->addMinutes(self::CACHE_MINUTES), fn () => $this->videos->getSlugs())]);
    }

    // GET /api/videos/sitemap: [{slug, modified}]
    public function sitemap(): JsonResponse
    {
        return response()->json(['data' => Cache::remember(Lang::key('videos:sitemap'), now()->addMinutes(self::CACHE_MINUTES), fn () => $this->videos->getSitemap())]);
    }

    // GET /api/videos/{slug}
    public function show(string $slug): JsonResponse
    {
        $video = Cache::remember(Lang::key("videos:slug:$slug"), now()->addMinutes(self::CACHE_MINUTES), fn () => $this->videos->getBySlug($slug));
        abort_if(! $video, 404, 'Video not found');

        return response()->json(['data' => $video]);
    }

    // POST …/{slug}/comments: a review {name, text, rating?} or a reply {text, parent} (SavesComments).
    public function comment(Request $request, string $slug): JsonResponse
    {
        return $this->saveComment($request, $this->videos->getId($slug), 'Video not found', withRating: true);
    }
}
