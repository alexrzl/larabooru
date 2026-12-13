<?php

namespace App\Services\Tags;

use App\Jobs\RewriteTagArraysJob;
use App\Models\Tag;
use App\Models\TagHistory;
use App\Models\User;
use App\Support\Tags\PostTagArrays;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Журнал изменений тега (ADR-0010) и откат к прежнему состоянию.
 *
 * Пишется при переименовании, смене категории/неоднозначности, отключении,
 * мягком удалении и откате. `changes` хранится как `{field: {from, to}}`.
 */
final class TagHistoryService
{
    /**
     * @param  array<string, mixed>  $changes
     */
    public function record(Tag $tag, ?User $user, string $action, array $changes = []): TagHistory
    {
        return TagHistory::query()->create([
            'tag_id' => $tag->getKey(),
            'user_id' => $user?->getKey(),
            'action' => $action,
            'changes' => $changes === [] ? null : $changes,
            'created_at' => now(),
        ]);
    }

    /**
     * Диф двух наборов полей в формате `{field: {from, to}}`.
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public function diff(array $before, array $after): array
    {
        $changes = [];

        foreach ($after as $field => $value) {
            $previous = $before[$field] ?? null;

            if ($this->comparable($previous) !== $this->comparable($value)) {
                $changes[$field] = ['from' => $previous, 'to' => $value];
            }
        }

        return $changes;
    }

    /**
     * Откат: применяет `from` из записи истории к тегу.
     */
    public function revert(Tag $tag, TagHistory $history, User $user): Tag
    {
        /** @var array<string, array{from: mixed, to: mixed}> $changes */
        $changes = $history->changes ?? [];

        $before = [
            'name' => $tag->name,
            'category' => $tag->category,
            'is_ambiguous' => (bool) $tag->is_ambiguous,
            'is_disabled' => (bool) $tag->is_disabled,
            'is_protected' => (bool) $tag->is_protected,
        ];

        $attributes = [];

        foreach (array_keys($changes) as $field) {
            if ($field === 'name') {
                $name = (string) ($changes['name']['from'] ?? $tag->name);
                $attributes['name'] = $name;
                $attributes['slug'] = Tag::generateUniqueSlug($name);
            } elseif (in_array($field, ['category', 'is_ambiguous', 'is_disabled', 'is_protected'], true)) {
                $attributes[$field] = $changes[$field]['from'];
            }
        }

        $nameChanged = array_key_exists('name', $attributes)
            && (string) $attributes['name'] !== (string) $before['name'];
        $categoryChanged = array_key_exists('category', $attributes)
            && (string) $attributes['category'] !== (string) $before['category'];

        if ($attributes !== []) {
            try {
                $tag->update($attributes);
            } catch (UniqueConstraintViolationException $exception) {
                // B7 ревью 2026-12-12: редкая гонка по `slug` — пока считали
                // уникальный slug, его занял другой тег. Повторяем с суффиксом.
                if (! isset($attributes['slug'])) {
                    throw $exception;
                }

                $attributes['slug'] = (string) $attributes['slug'].'-'.Str::lower(Str::random(6));
                $tag->update($attributes);
            }
        }

        // Шаг 4 ревью, follow-up: откат меняет имя/категорию так же, как
        // `RenameTagAction`, поэтому денормализация обновляется сразу, а не
        // ночной сверкой. `post:*`/related-кэш сбрасывает джоба (raw SQL
        // не поднимает события модели).
        if ($nameChanged || $categoryChanged) {
            DB::transaction(static fn (): int => PostTagArrays::syncForTag((int) $tag->getKey()));
            RewriteTagArraysJob::dispatch((int) $tag->getKey());
        }

        // Мягкое удаление/восстановление из истории.
        if (array_key_exists('deleted_at', $changes)) {
            $changes['deleted_at']['from'] === null ? $tag->restore() : $tag->delete();
        }

        $tag->refresh();

        $this->record($tag, $user, 'revert', [
            'revert_of' => ['from' => null, 'to' => $history->getKey()],
            'state' => [
                'from' => $before,
                'to' => [
                    'name' => $tag->name,
                    'category' => $tag->category,
                    'is_ambiguous' => (bool) $tag->is_ambiguous,
                    'is_disabled' => (bool) $tag->is_disabled,
                    'is_protected' => (bool) $tag->is_protected,
                ],
            ],
        ]);

        return $tag;
    }

    private function comparable(mixed $value): mixed
    {
        return is_bool($value) ? (int) $value : (is_scalar($value) || $value === null ? $value : json_encode($value));
    }
}
