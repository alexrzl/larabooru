<?php

namespace App\Services\Analytics;

use App\Jobs\RecordAnalyticsEventJob;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;

/**
 * Сбор аналитических событий (TZ_DEVELOPER.md, ФАЗА 8.1; dev-phase-08.md).
 *
 * `track()` не пишет в БД напрямую: событие уходит в очередь
 * (`RecordAnalyticsEventJob`), чтобы аналитика не тормозила запросы.
 * Персональные данные не хранятся — только хэши IP и сессии.
 *
 * Имена событий (ТЗ 8.2): `posts.uploaded`, `posts.viewed`, `users.registered`,
 * `users.active`, `comments.posted`, `searches.count`.
 */
final class AnalyticsService
{
    public function __construct(private readonly AnalyticsBufferContract $buffer) {}

    /**
     * @param  array<string, mixed>  $properties
     */
    public function track(string $event, array $properties = [], ?Model $subject = null): void
    {
        if (! (bool) config('analytics.enabled', true)) {
            return;
        }

        $row = [
            'event_type' => $event,
            'user_id' => $this->resolveUserId($subject),
            'subject_type' => $this->subjectType($subject),
            'subject_id' => $subject?->getKey(),
            'properties' => $properties,
            'session_hash' => $this->sessionHash(),
            'ip_hash' => $this->ipHash(),
            'created_at' => now()->toDateTimeString(),
        ];

        // G3 ревью 2026-12-12: сначала в Redis-буфер (одна команда на событие),
        // в БД — пачкой из `FlushAnalyticsBufferJob`. Если Redis недоступен,
        // откатываемся на прежний путь через очередь, чтобы не терять события.
        if ((bool) config('analytics.buffer.enabled', true) && $this->buffer->push($row)) {
            return;
        }

        RecordAnalyticsEventJob::dispatch(
            eventType: $event,
            userId: $this->resolveUserId($subject),
            subjectType: $this->subjectType($subject),
            subjectId: $subject?->getKey(),
            properties: $properties,
            sessionHash: $this->sessionHash(),
            ipHash: $this->ipHash(),
        );
    }

    /**
     * Хэш адреса с солью приложения: сам IP не хранится (ТЗ 8.1).
     *
     * С15 пост-ревью 2026-11-23: приведено к HMAC-схеме (как `sessionHash`),
     * ключ приложения — секрет, а не просто конкатенация.
     */
    private function ipHash(): ?string
    {
        $ip = request()->ip();

        return $ip === null ? null : hash_hmac('sha256', $ip, (string) config('app.key'));
    }

    /**
     * С15 пост-ревью 2026-11-23: раньше хэш сессии считался без соли
     * (`sha256($id)`), то есть по украденному значению можно было перебором
     * подтвердить конкретный идентификатор сессии. Теперь та же HMAC-схема,
     * что и у IP: без `app.key` хэш не воспроизвести.
     */
    private function sessionHash(): ?string
    {
        $id = request()->hasSession() ? request()->session()->getId() : null;

        return $id === null ? null : hash_hmac('sha256', $id, (string) config('app.key'));
    }

    private function userId(): ?int
    {
        /** @var User|null $user */
        $user = Auth::user();

        return $user?->getKey();
    }

    /**
     * Пользователь события: сессия, а если её нет (слушатель вызван вне
     * запроса — регистрация, очередь) — субъект события.
     */
    private function resolveUserId(?Model $subject): ?int
    {
        return $this->userId() ?? ($subject instanceof User ? (int) $subject->getKey() : null);
    }

    private function subjectType(?Model $subject): ?string
    {
        if ($subject === null) {
            return null;
        }

        // Полиморфные имена — по карте приложения (posts, comments, users…).
        return $subject->getMorphClass();
    }

    /**
     * Нормализация строки поиска: без лишних пробелов и в нижнем регистре,
     * чтобы агрегаты не размножались на регистр.
     */
    public function normalizeQuery(string $query): string
    {
        return Str::of($query)->squish()->lower()->limit(120, '')->value();
    }
}
