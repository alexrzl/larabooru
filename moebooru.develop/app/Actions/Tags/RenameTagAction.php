<?php

namespace App\Actions\Tags;

use App\Jobs\RewriteTagArraysJob;
use App\Models\Tag;
use App\Models\User;
use App\Services\Tags\TagResolverService;
use Illuminate\Validation\ValidationException;

/**
 * Переименование тега (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * Меняет `tags.name`/`slug` и запускает джобу пересчёта денормализованных
 * `posts.tags_array`/`tags_string` у затронутых постов (канонический порядок
 * ADR-0010). Состав `post_tag` не меняется — поэтому история не пишется.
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

        if ($name === $tag->name) {
            return $tag;
        }

        if (Tag::query()->where('name', $name)->exists()) {
            throw ValidationException::withMessages(['name' => __('common.tag_name_taken')]);
        }

        $tag->update([
            'name' => $name,
            'slug' => Tag::generateUniqueSlug($name),
        ]);

        RewriteTagArraysJob::dispatch((int) $tag->getKey());

        return $tag->refresh();
    }
}
