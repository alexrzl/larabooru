<?php

namespace App\Support\Users;

use App\Models\User;

/**
 * Генерация публичного handle пользователя (ADR-0023).
 *
 * `handle` — короткий уникальный идентификатор (`[a-z0-9_.-]`, 3–32 символа):
 * база — локальная часть e-mail, при совпадении добавляется суффикс `_2`, `_3`.
 */
final class HandleGenerator
{
    public const PATTERN = '/^[a-z0-9_.-]{3,32}$/';

    private const MAX_BASE_LENGTH = 24;

    public static function fromEmail(string $email): string
    {
        $local = (string) strtok($email, '@');
        $base = trim((string) preg_replace('/[^a-z0-9_.-]+/', '_', mb_strtolower($local)), '_.-');

        if (mb_strlen($base) < 3) {
            $base = 'user';
        }

        return mb_substr($base, 0, self::MAX_BASE_LENGTH);
    }

    /**
     * Свободный handle: база или база с числовым суффиксом.
     */
    public static function unique(string $base): string
    {
        $candidate = $base;
        $suffix = 1;

        while (User::query()->where('handle', $candidate)->exists()) {
            $suffix++;
            $candidate = $base.'_'.$suffix;
        }

        return $candidate;
    }

    /**
     * Свободен ли handle для пользователя (при правке — кроме самого себя).
     */
    public static function isFree(string $handle, ?int $exceptUserId = null): bool
    {
        return ! User::query()
            ->where('handle', $handle)
            ->when($exceptUserId !== null, static fn ($query) => $query->whereKeyNot($exceptUserId))
            ->exists();
    }
}
