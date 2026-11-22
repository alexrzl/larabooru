<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreForumPostRequest;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;

/**
 * Ответы в теме форума (TZ_AI.md Фаза 7.7).
 *
 * Отдельной политики `forum_posts` нет (docs/ai-phase-05.md), поэтому право
 * отвечать проверяется по `ForumTopicPolicy::create` (`forum.create`).
 * Закрытая тема ответы не принимает.
 */
final class ForumPostController extends Controller
{
    #[Authorize('create', ForumTopic::class)]
    public function store(StoreForumPostRequest $request, ForumTopic $topic): RedirectResponse
    {
        abort_if($topic->is_locked, 403, __('common.forum_topic_locked'));

        $data = $request->validated();

        ForumPost::query()->create([
            'topic_id' => $topic->getKey(),
            'parent_id' => $data['parent_id'] ?? null,
            'creator_id' => $request->user()?->getKey(),
            'body' => (string) $data['body'],
        ]);

        $topic->increment('response_count');

        return back()->with('success', __('common.comment_added'));
    }

    public function destroy(Request $request, ForumTopic $topic, ForumPost $post): RedirectResponse
    {
        abort_unless($request->user()?->can('forum.moderate'), 403);
        abort_unless($post->topic_id === $topic->getKey(), 404);

        $post->delete();
        $topic->decrement('response_count');

        return back()->with('success', __('common.deleted'));
    }
}
