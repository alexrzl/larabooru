<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreDmailRequest;
use App\Http\Requests\UpdateDmailRequest;
use App\Http\Resources\JsonApi\DmailResource;
use App\Http\Resources\JsonApi\DmailThreadResource;
use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\User;
use App\Support\Inertia\PaginationProps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Attributes\Controllers\Authorize;
use Illuminate\Support\Facades\DB;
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
            // Всего непрочитанных: страница синхронизирует счётчик в шапке/навигации.
            'unreadTotal' => (int) Dmail::query()
                ->where('to_id', $userId)
                ->where('has_seen', false)
                ->count(),
            'can' => ['create' => (bool) $request->user()?->can('create', Dmail::class)],
        ]);
    }

    #[Authorize('create', Dmail::class)]
    /**
     * Форма нового сообщения — модалка на «Входящих» (согласовано 2026-11-26).
     */
    public function create(): RedirectResponse
    {
        return redirect()->route('dmails.index', ['modal' => 'create']);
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

        // Открытие треда = прочтение: письма адресата становятся `has_seen`.
        Dmail::query()
            ->where('thread_id', $thread->getKey())
            ->where('to_id', $userId)
            ->where('has_seen', false)
            ->update(['has_seen' => true]);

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
        $userId = (int) $user?->getKey();

        $threadId = $data['thread_id'] ?? null;
        $thread = null;

        if ($threadId !== null) {
            $thread = DmailThread::query()->findOrFail((int) $threadId);

            // В существующий тред пишут только участники.
            $isParticipant = $thread->dmails()
                ->where(fn (Builder $builder): Builder => $builder
                    ->where('from_id', $userId)
                    ->orWhere('to_id', $userId))
                ->exists();

            abort_unless($isParticipant, 403);
        }

        // Кому адресовано: новый тред — `to_id` из формы, ответ — второй участник.
        $recipientId = $thread === null
            ? (int) $data['to_id']
            : $this->otherParticipantId($thread, $userId);

        // B22 (ревью 2026-11-28): сначала проверки получателя, и только потом
        // запись. Раньше тред создавался до них, и на каждом `back()->with('error')`
        // в БД оставался тред без письма.
        if ($recipientId === $userId) {
            return back()->with('error', __('common.dmail_self'));
        }

        $recipient = User::query()->find($recipientId);

        if ($recipient === null) {
            return back()->with('error', __('common.post_not_found'));
        }

        if ($recipient->settings?->receive_dmails === false) {
            return back()->with('error', __('common.dmail_recipient_off'));
        }

        // Тред (для нового сообщения) и письмо — одна транзакция: если письмо
        // не создалось, тред тоже не останется висеть пустым.
        $thread = DB::transaction(function () use ($thread, $data, $userId, $recipientId): DmailThread {
            $thread ??= DmailThread::query()->create([
                'subject' => (string) $data['subject'],
                'creator_id' => $userId,
            ]);

            Dmail::query()->create([
                'thread_id' => $thread->getKey(),
                'from_id' => $userId,
                'to_id' => $recipientId,
                'body' => (string) $data['body'],
                'has_seen' => false,
            ]);

            return $thread;
        });

        return redirect()->route('dmails.show', $thread)->with('success', __('common.dmail_sent'));
    }

    /**
     * Собеседник для ответа в существующий тред: все участники минус текущий.
     */
    /**
     * Правка своего отправленного сообщения (только автор, только текст).
     */
    public function update(UpdateDmailRequest $request, Dmail $dmail): RedirectResponse
    {
        $dmail->update([
            'body' => (string) $request->validated()['body'],
            'edited_at' => now(),
        ]);

        return back()->with('success', __('common.saved'));
    }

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
