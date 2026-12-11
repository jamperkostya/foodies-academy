<?php

namespace App\Http\Controllers\Api;

use App\Services\ApiTokens;
use App\Services\Comments;
use App\Support\Lang;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * POST …/{slug}/comments {name, text, rating?} or a reply {text, parent} — pending until
 * approved in WordPress. Stars are optional. Only logged-in visitors reply: the reply is
 * signed with their account name.
 */
trait SavesComments
{
    protected function saveComment(Request $request, ?int $postId, string $notFound, bool $withRating = false): JsonResponse
    {
        $data = $request->validate([
            'parent' => 'nullable|integer|min:1',
            'name' => 'exclude_with:parent|required|string|min:2|max:60',
            'text' => 'required|string|min:3|max:3000',
            'rating' => $withRating ? 'exclude_with:parent|nullable|integer|min:1|max:5' : 'exclude',
        ]);
        abort_if(! $postId, 404, $notFound);
        $comments = app(Comments::class);
        $text = strip_tags(trim($data['text']));

        if (isset($data['parent'])) {
            $token = $request->bearerToken();
            $author = $token ? $comments->author((int) app(ApiTokens::class)->userId($token)) : null;
            if (! $author) {
                return response()->json(['message' => Lang::text('Войдите в аккаунт, чтобы ответить', 'Please log in to reply')], 401);
            }
            // Only a comment shown on this page can be answered.
            if (! $comments->isShown($postId, $data['parent'])) {
                return response()->json(['message' => Lang::text('Комментарий не найден', 'Comment not found')], 422);
            }
            $comments->addPending($postId, $author->name, $text, null, (string) $request->ip(), (string) $request->userAgent(),
                $data['parent'], $author->id, $author->email);
        } else {
            $comments->addPending($postId, strip_tags(trim($data['name'])), $text, $data['rating'] ?? null,
                (string) $request->ip(), (string) $request->userAgent());
        }

        return response()->json(['message' => Lang::text('Комментарий отправлен на модерацию', 'Your comment will appear after moderation')], 201);
    }
}
