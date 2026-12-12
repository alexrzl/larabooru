<?php

namespace App\Jobs;

use App\Models\Tag;
use App\Repositories\PostRepository;
use App\Services\Tags\RelatedTagsService;
use App\Support\Tags\PostTagArrays;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Пересчёт `posts.tags_array`/`tags_string` у постов с изменённым тегом
 * (TZ_DEVELOPER.md 6.2, AI-Фаза 6): после переименования тега состав `post_tag`
 * не меняется, но канонический порядок (ADR-0010) — может. История не пишется.
 */
#[Tries(3)]
final class RewriteTagArraysJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $tagId)
    {
        $this->onQueue('default');
    }

    public function handle(): void
    {
        $tag = Tag::query()->find($this->tagId);

        if ($tag === null) {
            return;
        }

        $postsRepo = app(PostRepository::class);

        $tag->posts()->chunkById(500, static function ($posts) use ($postsRepo): void {
            $postIds = [];

            foreach ($posts as $post) {
                PostTagArrays::sync($post);
                $postIds[] = (int) $post->getKey();
            }

            // `saveQuietly` в PostTagArrays не сбрасывает `post:{id}`-кэш.
            $postsRepo->invalidateCacheForMany($postIds);
        });

        // Состав `post_tag` не менялся — счётчики не трогаем. Но имя тега
        // изменилось: сбрасываем его `cached_related` и пересчитываем.
        //
        // У соседей в `cached_related` остаётся старое имя до истечения TTL
        // (24 ч) — осознанно: перебирать все теги, со-встречающиеся с
        // переименованным, на большом теге дороже выгоды; ночной пересчёт
        // связанных тегов выравнивает.
        $related = app(RelatedTagsService::class);
        $related->invalidate((int) $tag->getKey());
        RecomputeRelatedTagsJob::dispatch([(int) $tag->getKey()]);
    }
}
