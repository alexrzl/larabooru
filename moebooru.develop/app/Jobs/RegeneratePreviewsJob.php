<?php

namespace App\Jobs;

use App\Models\Post;
use App\Models\PostFile;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Storage;

/**
 * Перегенерация превью поста (TZ_DEVELOPER.md 3.2): копирует оригинал во временный
 * файл, очищает коллекцию медиа и повторно запускает обработку (конверсии + `post_files`).
 */
final class RegeneratePreviewsJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function __construct(public readonly int $postId)
    {
        $this->onQueue('images');
    }

    public function handle(): void
    {
        $post = Post::query()->findOrFail($this->postId);
        $disk = Storage::disk((string) config('media.disk', 'media'));

        $original = $post->files()->where('type', PostFile::TYPE_ORIGINAL)->first();

        if ($original === null || ! $disk->exists($original->path)) {
            return;
        }

        $tempPath = 'tmp/regenerate-'.$post->id.'-'.basename($original->path);
        $disk->copy($original->path, $tempPath);

        $post->clearMediaCollection('original');
        $post->clearMediaCollection('frames');
        $post->files()->delete();

        $rawTags = $post->getAttribute('tags_array');
        $tags = [];

        if (is_array($rawTags)) {
            foreach ($rawTags as $tag) {
                if (is_string($tag)) {
                    $tags[] = $tag;
                }
            }
        }

        ProcessUploadedPostJob::dispatch($post->id, $tempPath, $tags);
    }
}
