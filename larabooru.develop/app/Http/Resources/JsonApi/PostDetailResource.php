<?php

namespace App\Http\Resources\JsonApi;

use App\Models\Post;
use App\Models\PostFile;
use App\Models\Tag;
use App\Support\Media\MediaUrl;
use Illuminate\Http\Request;

/**
 * Пост, полная карточка (TZ_DEVELOPER.md 10.3): все поля `PostResource` плюс
 * `source`, `file_size`, `md5`, `parent_id`, `has_children`, `favorites_count`,
 * `files: { original, preview, sample, frames }`, `tags` с категориями,
 * `created_at`, `user` (краткий `UserResource`).
 *
 * **Решение:** в кратком `PostResource` поле `tags` — список имён (`string[]`),
 * в полном — список объектов `{name, category, post_count}` (как требует ТЗ).
 */
final class PostDetailResource extends PostResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        /** @var Post $post */
        $post = $this->resource;

        return array_merge(parent::toArray($request), [
            // Числовой id для блока информации (публичный ULID остаётся в ulid).
            'id' => (int) $post->getKey(),
            'source' => $post->source,
            'file_size' => $post->file_size,
            'md5' => $post->md5,
            'parent_id' => $post->parent_id,
            'has_children' => (bool) $post->has_children,
            'favorites_count' => $post->favorites_count,
            // Скачивания (ADR-0025): одно число на пост, растёт на `?download=1`.
            'downloads_count' => $post->downloads_count,
            // Голос текущего пользователя: 1, -1 или 0 (AI-Фаза 6.1, `VoteWidget`).
            'my_vote' => $this->myVote($request, $post),
            'frames_count' => $post->frames_count,
            'is_warehoused' => (bool) $post->is_warehoused,
            'status' => $post->status,
            'visibility' => $post->visibility,
            // Автор для блока информации: resolve() не отдаёт связи, поэтому
            // кладём публичный срез явно (2026-11-27).
            'user' => $this->author($post),
            'files' => MediaUrl::files($post),
            'downloads' => $this->downloads($post),
            'tags' => $this->tagsWithCategories($post),
            'created_at' => $post->created_at?->toIso8601String(),
        ]);
    }

    /**
     * @return array<string, class-string<JsonApiResource>>
     */
    protected function relationships(Request $request): array
    {
        return array_merge(parent::relationships($request), [
            'parent' => PostResource::class,
        ]);
    }

    /**
     * Голос текущего пользователя: 1, -1 или 0 (гость не голосует).
     */
    private function myVote(Request $request, Post $post): int
    {
        $user = $request->user();

        if ($user === null) {
            return 0;
        }

        return (int) ($post->votes()->where('user_id', $user->getKey())->value('score') ?? 0);
    }

    /**
     * Публичный срез автора: имя, handle и аватар.
     *
     * @return array{id: int, name: string, handle: ?string, avatar_url: ?string}|null
     */
    private function author(Post $post): ?array
    {
        $user = $post->user;

        if ($user === null) {
            return null;
        }

        return [
            'id' => (int) $user->getKey(),
            'name' => (string) $user->name,
            'handle' => $user->handle,
            'avatar_url' => MediaUrl::forPath($user->profile?->avatar_path),
        ];
    }

    /**
     * Ссылки на скачивание для блока «Опции» (открываются в новом окне).
     *
     * `full` — увеличенная версия: JPG полного размера у PNG-оригиналов,
     * иначе сам оригинал. `png` — только если оригинал PNG.
     *
     * @return array{full: array{url: string, size: int, format: string}|null, png: array{url: string, size: int}|null}
     */
    private function downloads(Post $post): array
    {
        $files = $post->relationLoaded('files') ? $post->files : $post->files()->get();
        $original = $files->firstWhere('type', PostFile::TYPE_ORIGINAL);
        $jpg = $files->firstWhere('type', PostFile::TYPE_ORIGINAL_JPG);
        $sample = $files->firstWhere('type', PostFile::TYPE_SAMPLE);

        // «Увеличенная версия»: JPG (если есть) → оригинал → семпл.
        // Семпл нужен, когда в админке выключено «сохранять оригинал».
        if ($jpg instanceof PostFile) {
            $fullUrl = MediaUrl::originalJpg($post);
            $fullSize = (int) $jpg->size;
            $fullFormat = pathinfo((string) $jpg->path, PATHINFO_EXTENSION) ?: 'jpg';
        } elseif ($original instanceof PostFile) {
            $fullUrl = MediaUrl::original($post);
            $fullSize = (int) $original->size;
            $fullFormat = (string) $post->file_ext;
        } elseif ($sample instanceof PostFile) {
            $fullUrl = MediaUrl::sample($post);
            $fullSize = (int) $sample->size;
            $fullFormat = pathinfo((string) $sample->path, PATHINFO_EXTENSION) ?: 'webp';
        } else {
            $fullUrl = null;
            $fullSize = 0;
            $fullFormat = (string) $post->file_ext;
        }

        $isPng = $post->file_ext === 'png';

        return [
            'full' => $fullUrl === null ? null : [
                'url' => $fullUrl,
                'size' => $fullSize,
                'format' => $fullFormat,
            ],
            // PNG-оригинал отдаём только если его действительно храним.
            'png' => $isPng && $original instanceof PostFile
                ? ['url' => (string) MediaUrl::original($post), 'size' => (int) $original->size]
                : null,
        ];
    }

    /**
     * @return list<array{name: string, category: string, post_count: int}>
     */
    private function tagsWithCategories(Post $post): array
    {
        $names = $post->tags_array ?? [];

        if ($names === []) {
            return [];
        }

        $tags = Tag::query()
            ->whereIn('name', $names)
            // withCount — живой счётчик постов, не полагаемся на кэш post_count (2026-11-27).
            ->withCount('posts')
            ->get(['name', 'category', 'post_count', 'is_disabled'])
            ->keyBy('name');

        // Отключённые теги не показываем на странице поста (согласовано
        // 2026-11-27). Тег без строки в `tags` (легаси/фикстуры) оставляем:
        // имя пришло из `tags_array`, значит оно относится к посту.
        $names = array_values(array_filter(
            $names,
            static function (string $name) use ($tags): bool {
                $tag = $tags->get($name);

                return ! $tag instanceof Tag || ! $tag->is_disabled;
            },
        ));

        return array_map(static function (string $name) use ($tags): array {
            $tag = $tags->get($name);

            return [
                'name' => $name,
                'category' => $tag instanceof Tag ? $tag->category : Tag::CATEGORY_GENERAL,
                'post_count' => $tag instanceof Tag
                    ? (int) ($tag->posts_count ?? $tag->post_count)
                    : 0,
            ];
        }, $names);
    }
}
