<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Resources\JsonApi\DmailResource;
use App\Http\Resources\JsonApi\DmailThreadResource;
use App\Models\Dmail;
use App\Models\DmailThread;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * DMail API v1 (TZ_DEVELOPER.md 7.2, AI-Фаза 7, батч C).
 *
 * Список — только «свои» переписки, критерий совпадает с веб-`DmailController::index()`:
 * `whereHas('dmails')` по `from_id`/`to_id`. Тред без писем (например, оставшийся
 * от старого бага B22) не показывается никому; раньше автор видел его по
 * `creator_id`. Чужой тред → 404 (не раскрываем существование). У `dmail_threads`
 * нет `updated_at` (append-only), поэтому список сортируется по `created_at`.
 */
final class DmailController extends Controller
{
    private const PER_PAGE = 30;

    private const MAX_PER_PAGE = 100;

    public function index(Request $request): JsonResponse
    {
        $user = $request->user();
        $perPage = min(self::MAX_PER_PAGE, max(1, (int) $request->query('per_page', self::PER_PAGE)));

        $threads = DmailThread::query()
            ->whereHas('dmails', fn (Builder $builder): Builder => $builder
                ->where('from_id', $user->getKey())
                ->orWhere('to_id', $user->getKey()))
            ->with('creator')
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();

        $unread = Dmail::query()
            ->where('to_id', $user->getKey())
            ->where('has_seen', false)
            ->selectRaw('thread_id, count(*) as aggregate')
            ->groupBy('thread_id')
            ->pluck('aggregate', 'thread_id')
            ->all();

        $keyed = [];

        foreach ($unread as $threadId => $count) {
            $keyed[(string) $threadId] = (int) $count;
        }

        return response()->json([
            'data' => $threads->getCollection()
                ->map(fn (DmailThread $thread): array => (new DmailThreadResource($thread))->resolve())
                ->all(),
            'unread' => $keyed,
            'meta' => [
                'current_page' => $threads->currentPage(),
                'last_page' => $threads->lastPage(),
                'per_page' => $threads->perPage(),
                'total' => $threads->total(),
            ],
        ]);
    }

    public function show(Request $request, DmailThread $thread): JsonResponse
    {
        $userId = (int) $request->user()->getKey();

        $participates = (int) $thread->creator_id === $userId
            || $thread->dmails()
                ->where(fn ($query) => $query->where('from_id', $userId)->orWhere('to_id', $userId))
                ->exists();

        abort_unless($participates, 404);

        $messages = $thread->dmails()
            ->with('sender')
            ->orderBy('created_at')
            ->orderBy('id')
            ->get();

        return response()->json([
            'data' => [
                'thread' => (new DmailThreadResource($thread))->resolve(),
                'messages' => $messages
                    ->map(fn (Dmail $dmail): array => (new DmailResource($dmail))->resolve())
                    ->all(),
            ],
        ]);
    }
}
