<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDmailRequest;
use App\Http\Resources\JsonApi\DmailResource;
use App\Http\Resources\JsonApi\DmailThreadResource;
use App\Models\Dmail;
use App\Models\DmailThread;
use App\Support\Inertia\PaginationProps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Личные сообщения (TZ_AI.md Фаза 7.10, props — docs/props-contract.md).
 *
 * Видны только участникам переписки: `DmailPolicy::view` проверяет
 * `from_id`/`to_id`. Отправка — минимальный insert (тривиальное создание,
 * TZ_AI.md 0.4 п.3); broadcast `DmailReceived` — Фаза 6.
 */
final class DmailController extends Controller
{
    private const PER_PAGE = 30;

    #[Authorize('create', Dmail::class)]
    public function index(Request $request): Response
    {
        $userId = (int) $request->user()?->getKey();

        $threads = DmailThread::query()
            ->whereHas('dmails', fn (Builder $builder): Builder => $builder
                ->where('from_id', $userId)
                ->orWhere('to_id', $userId))
            ->with(['dmails' => fn ($query) => $query->orderByDesc('id')])
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString();

        // Непрочитанные — по каждому треду страницы; ключ — ULID треда (страница знает только его).
        $counts = Dmail::query()
            ->whereIn('thread_id', $threads->pluck('id'))
            ->where('to_id', $userId)
            ->where('has_seen', false)
            ->groupBy('thread_id')
            ->selectRaw('thread_id, count(*) as aggregate')
            ->pluck('aggregate', 'thread_id')
            ->all();

        $ulids = $threads->getCollection()->pluck('ulid', 'id')->all();
        $unread = [];

        foreach ($counts as $threadId => $count) {
            $ulid = $ulids[(int) $threadId] ?? null;

            if ($ulid !== null) {
                $unread[$ulid] = (int) $count;
            }
        }

        return Inertia::render('dmails/Index', [
            'threads' => PaginationProps::wrap($threads, DmailThreadResource::class),
            'unread' => $unread,
            'can' => ['create' => (bool) $request->user()?->can('create', Dmail::class)],
        ]);
    }

    #[Authorize('create', Dmail::class)]
    public function create(): Response
    {
        return Inertia::render('dmails/Create');
    }

    public function show(Request $request, DmailThread $thread): Response
    {
        $userId = (int) $request->user()?->getKey();

        $isParticipant = $thread->dmails()
            ->where(fn (Builder $builder): Builder => $builder
                ->where('from_id', $userId)
                ->orWhere('to_id', $userId))
            ->exists();

        abort_unless($isParticipant, 403);

        $thread->load(['dmails' => fn ($query) => $query->orderBy('id'), 'dmails.sender']);

        return Inertia::render('dmails/Show', [
            'thread' => [
                'id' => $thread->id,
                'subject' => $thread->subject,
                'created_at' => $thread->created_at?->toIso8601String(),
            ],
            'messages' => DmailResource::collection($thread->dmails)->resolve(),
            'can' => ['reply' => (bool) $request->user()?->can('create', Dmail::class)],
        ]);
    }

    #[Authorize('create', Dmail::class)]
    public function store(StoreDmailRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $user = $request->user();

        $threadId = $data['thread_id'] ?? null;

        if ($threadId === null) {
            $thread = DmailThread::query()->create([
                'subject' => (string) $data['subject'],
                'creator_id' => $user?->getKey(),
            ]);
        } else {
            $thread = DmailThread::query()->findOrFail((int) $threadId);

            // В существующий тред пишут только участники.
            $isParticipant = $thread->dmails()
                ->where(fn (Builder $builder): Builder => $builder
                    ->where('from_id', $user?->getKey())
                    ->orWhere('to_id', $user?->getKey()))
                ->exists();

            abort_unless($isParticipant, 403);
        }

        Dmail::query()->create([
            'thread_id' => $thread->getKey(),
            'from_id' => $user?->getKey(),
            'to_id' => $threadId === null ? (int) $data['to_id'] : $this->otherParticipantId($thread, (int) $user?->getKey()),
            'body' => (string) $data['body'],
            'has_seen' => false,
        ]);

        return redirect()->route('dmails.show', $thread)->with('success', __('common.saved'));
    }

    /**
     * Собеседник для ответа в существующий тред: все участники минус текущий.
     */
    private function otherParticipantId(DmailThread $thread, int $userId): int
    {
        $otherId = $thread->dmails()
            ->get(['from_id', 'to_id'])
            ->flatMap(static fn (Dmail $dmail): array => [$dmail->from_id, $dmail->to_id])
            ->filter(static fn (?int $id): bool => $id !== null && $id !== $userId)
            ->unique()
            ->first();

        return (int) ($otherId ?? $userId);
    }
}
