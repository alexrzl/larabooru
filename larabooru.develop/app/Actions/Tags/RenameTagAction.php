<?php

namespace App\Actions\Tags;

use App\Jobs\RewriteTagArraysJob;
use App\Models\Tag;
use App\Models\User;
use App\Services\Tags\TagResolverService;
use App\Support\Tags\PostTagArrays;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Обновление тега: имя, категория, флаги (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * B3 ревью 2026-12-12: имя/категория и `posts.tags_array`/`tags_string` всех
 * постов тега меняются **синхронно в одной транзакции** (`PostTagArrays::syncForTag`).
 * Раньше денормализация обновлялась async-джобой — до её завершения поиск по
 * новому имени не находил постов, а упавшая джоба оставляла расхождение навсегда.
 * `RewriteTagArraysJob` остаётся только ради инвалидации `post:*`/related-кэша
 * и как идемпотентный бэкстоп.
 *
 * Гонка «проверили имя — заняли другим» закрывается `UniqueConstraintViolationException`
 * на уровне уникального индекса (`tags.name`/`tags.slug`), а не только pre-check.
 */
final class RenameTagAction
{
    public function __construct(private readonly TagResolverService $resolver) {}

    /**
     * @param  array<string, mixed>  $data  результат `UpdateTagRequest::validated()`
     */
    public function execute(User $user, Tag $tag, array $data): Tag
    {
        $name = $this->resolver->normalizeName((string) ($data['name'] ?? $tag->name));

        if ($name === '') {
            throw ValidationException::withMessages(['name' => __('common.tag_name_required')]);
        }

        $category = (string) ($data['category'] ?? $tag->category);
        $nameChanged = $name !== $tag->name;
        $categoryChanged = $category !== $tag->category;

        // Быстрый дружелюбный путь; авторитетна ловля unique ниже.
        if ($nameChanged && Tag::query()->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => __('common.tag_name_taken')]);
        }

        $attributes = array_filter([
            'name' => $nameChanged ? $name : null,
            'slug' => $nameChanged ? Tag::generateUniqueSlug($name) : null,
            'category' => $categoryChanged ? $category : null,
            'is_ambiguous' => array_key_exists('is_ambiguous', $data) ? (bool) $data['is_ambiguous'] : null,
            'is_protected' => array_key_exists('is_protected', $data) ? (bool) $data['is_protected'] : null,
        ], static fn (mixed $value): bool => $value !== null);

        if ($attributes === []) {
            return $tag;
        }

        DB::transaction(function () use ($tag, $attributes, $nameChanged, $categoryChanged): void {
            try {
                $tag->update($attributes);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['name' => __('common.tag_name_taken')]);
            }

            // Имя меняет содержимое, категория — канонический порядок; оба
            // фиксируем сразу, чтобы поиск и `tags_string` не отставали.
            if ($nameChanged || $categoryChanged) {
                PostTagArrays::syncForTag((int) $tag->getKey());
            }
        });

        if ($nameChanged || $categoryChanged) {
            RewriteTagArraysJob::dispatch((int) $tag->getKey());
        }

        return $tag->refresh();
    }
}
