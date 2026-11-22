<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\ForumPostResource;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Forum API v1: ответы в теме (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Создание ответа повторяет правила веб-формы: тема не закрыта, `body` 1..10000,
 * `response_count` инкрементируется. Создание новых тем — веб-интерфейс.
 */
final class ForumReplyController extends Controller
{
    public function store(Request $request, ForumTopic $topic): JsonResponse
    {
        if ($topic->is_locked) {
            throw ValidationException::withMessages(['topic' => __('common.forum_topic_locked')]);
        }

        $data = $request->validate([
            'body' => ['required', 'string', 'min:1', 'max:10000'],
        ]);

        $reply = ForumPost::query()->create([
            'topic_id' => $topic->getKey(),
            'user_id' => $request->user()->getKey(),
            'body' => (string) $data['body'],
        ]);

        $topic->increment('response_count');

        return response()->json(['data' => (new ForumPostResource($reply))->resolve()], 201);
    }
}
