<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Comments;
use App\Services\Lifehacks;
use App\Support\Lang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class LifehacksController extends Controller
{
    use SavesComments;

    private const CACHE_MINUTES = 10;

    public function __construct(private Lifehacks $lifehacks) {}

    // GET /api/lifehacks → all, newest first
    public function index(): JsonResponse
    {
        return response()->json(['data' => Cache::remember(Lang::key('lifehacks:all'), now()->addMinutes(self::CACHE_MINUTES), fn () => $this->lifehacks->getAll())]);
    }

    // GET /api/lifehacks/sitemap: [{slug, modified}]
    public function sitemap(): JsonResponse
    {
        return response()->json(['data' => Cache::remember(Lang::key('lifehacks:sitemap'), now()->addMinutes(self::CACHE_MINUTES), fn () => $this->lifehacks->getSitemap())]);
    }

    // GET /api/lifehacks/{slug}
    public function show(string $slug): JsonResponse
    {
        $lifehack = Cache::remember(Lang::key("lifehacks:slug:$slug"), now()->addMinutes(self::CACHE_MINUTES), fn () => $this->lifehacks->getBySlug($slug));
        abort_if(! $lifehack, 404, 'Lifehack not found');

        return response()->json(['data' => $lifehack]);
    }

    // POST …/{slug}/comments: a review {name, text} or a reply {text, parent} (SavesComments).
    public function comment(Request $request, string $slug): JsonResponse
    {
        return $this->saveComment($request, $this->lifehacks->getId($slug), 'Lifehack not found');
    }
}
