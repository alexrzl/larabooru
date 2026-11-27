<?php

namespace App\Http\Controllers;

use App\Events\DmailReceived;
use App\Events\ForumReplyPosted;
use App\Events\UserNotificationCreated;
use App\Http\Requests\StoreForumPostRequest;
use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\ForumPost;
use App\Models\ForumTopic;
use App\Models\User;
use App\Notifications\ForumReplyNotification;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\DB;

/**
 * Ответы в теме форума (TZ_AI.md Фаза 7.7).
 *
 * Ответы — один уровень: ответ на ответ прикрепляется к корневому сообщению.
 * Родитель обязан принадлежать той же теме. Автору родителя уходит уведомление
 * в шапку и DMail (если он не отключил личные сообщения) — как у комментариев.
 */
final class ForumPostController extends Controller
{
    #[Authorize('create', ForumTopic::class)]
    public function store(StoreForumPostRequest $request, ForumTopic $topic): RedirectResponse
    {
        abort_if($topic->is_locked, 403, __('common.forum_topic_locked'));

        $data = $request->validated();
        $parent = $this->resolveParent($topic, $data['parent_ulid'] ?? null);

        $post = ForumPost::query()->create([
            'topic_id' => $topic->getKey(),
            'parent_id' => $parent?->getKey(),
            'creator_id' => $request->user()?->getKey(),
            'body' => (string) $data['body'],
        ]);

        $topic->increment('response_count');

        ForumReplyPosted::dispatch($post);

        if ($parent !== null && $request->user() !== null) {
            $this->notifyParentAuthor($request->user(), $post, $parent);
        }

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

    /**
     * Родитель из публичного ULID: только из этой темы, ответ на ответ
     * схлопывается к корневому сообщению.
     */
    private function resolveParent(ForumTopic $topic, ?string $parentUlid): ?ForumPost
    {
        if ($parentUlid === null || $parentUlid === '') {
            return null;
        }

        $parent = ForumPost::query()
            ->where('ulid', $parentUlid)
            ->where('topic_id', $topic->getKey())
            ->first();

        if ($parent === null) {
            return null;
        }

        if ($parent->parent_id !== null) {
            $root = ForumPost::query()->whereKey($parent->parent_id)->first();

            if ($root !== null) {
                return $root;
            }
        }

        return $parent;
    }

    private function notifyParentAuthor(User $author, ForumPost $reply, ForumPost $parent): void
    {
        if ($parent->creator_id === null) {
            return;
        }

        $recipient = User::query()->find($parent->creator_id);

        if ($recipient === null || (int) $recipient->getKey() === (int) $author->getKey()) {
            return;
        }

        $recipient->notify(new ForumReplyNotification($reply, $parent));

        $notification = $recipient->notifications()->latest()->first();

        if ($notification !== null) {
            UserNotificationCreated::dispatch((int) $recipient->getKey(), [
                'notification_id' => $notification->id,
                'unread_count' => $recipient->unreadNotifications()->count(),
            ]);
        }

        if ($recipient->settings?->receive_dmails === false) {
            return;
        }

        $reply->loadMissing('topic');
        $excerpt = mb_substr(trim(strip_tags((string) $reply->body)), 0, 200);
        $url = url('/forum/'.$reply->topic?->ulid);

        $thread = DB::transaction(function () use ($author, $recipient, $excerpt, $url): Dmail {
            $thread = DmailThread::query()->create([
                'subject' => __('common.forum_reply_dmail_subject'),
                'creator_id' => $author->getKey(),
            ]);

            return Dmail::query()->create([
                'thread_id' => $thread->getKey(),
                'from_id' => $author->getKey(),
                'to_id' => $recipient->getKey(),
                'body' => __('common.forum_reply_dmail_body', ['excerpt' => $excerpt, 'url' => $url]),
                'has_seen' => false,
            ]);
        });

        DmailReceived::dispatch($thread);
    }
}
