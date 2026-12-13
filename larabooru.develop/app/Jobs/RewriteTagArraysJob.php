<?php

namespace App\Jobs;

use App\Models\Tag;
use App\Repositories\PostRepository;
use App\Services\Tags\RelatedTagsService;
use App\Support\Tags\PostTagArrays;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\Attributes\Timeout;
use Illuminate\Queue\Attributes\Tries;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\DB;

/**
 * Пересчёт `posts.tags_array`/`tags_string` у постов с изменённым тегом
 * (TZ_DEVELOPER.md 6.2, AI-Фаза 6): после переименования тега состав `post_tag`
 * не меняется, но канонический порядок (ADR-0010) — может.
 *
 * B3 ревью 2026-12-12: сама денормализация теперь обновляется синхронно в
 * `RenameTagAction` (одним SQL `PostTagArrays::syncForTag`). Эта джоба остаётся
 * бэкстопом/ремонтом и отвечает за `post:*`/related-кэш: `syncForTag` — сырой
 * `UPDATE`, наблюдатель модели не срабатывает, поэтому кэш сбрасываем здесь.
 * Счётчики тегов не трогаем — состав `post_tag` не менялся.
 */
#[Tries(2)]
#[Timeout(600)]
final class RewriteTagArraysJob implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $tagId)
    {
        // G5 ревью 2026-12-12: длинная джоба — соединение `long`, очередь `tags`.
        $this->onConnection('long');
        $this->onQueue('tags');
    }

    public function uniqueId(): string
    {
        return (string) $this->tagId;
    }

    public function handle(): void
    {
        $tag = Tag::query()->find($this->tagId);

        if ($tag === null) {
            return;
        }

        // Идемпотентно: при переименовании это уже сделано синхронно (no-op).
        PostTagArrays::syncForTag((int) $tag->getKey());

        $postsRepo = app(PostRepository::class);

        // Сброс `post:{id}`-кэша чанками: на большом теге не держим все id в памяти.
        DB::table('post_tag')
            ->where('tag_id', (int) $tag->getKey())
            ->select('post_id')
            ->orderBy('post_id')
            ->chunkById(500, static function ($rows) use ($postsRepo): void {
                $postIds = array_values(array_map(static fn (mixed $row): int => (int) $row->post_id, $rows->all()));

                $postsRepo->invalidateCacheForMany($postIds);
            }, 'post_id', 'post_id');

        // Имя тега изменилось — его `cached_related` и ключ кэша сбрасываем.
        // У соседей в `cached_related` останется старое имя до TTL/ночного
        // пересчёта (осознанно: перебор всех со-встречающихся тегов дорог).
        $related = app(RelatedTagsService::class);
        $related->invalidate((int) $tag->getKey());
        RecomputeRelatedTagsJob::dispatch([(int) $tag->getKey()]);
    }
}
