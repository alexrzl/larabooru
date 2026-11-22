<?php

namespace App\Jobs;

use App\Models\Tag;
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

        $tag->posts()->chunkById(500, static function ($posts): void {
            foreach ($posts as $post) {
                PostTagArrays::sync($post);
            }
        });
    }
}
