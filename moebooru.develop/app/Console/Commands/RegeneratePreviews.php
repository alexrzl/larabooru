<?php

namespace App\Console\Commands;

use App\Jobs\RegeneratePreviewsJob;
use App\Models\Post;
use Illuminate\Console\Command;

/**
 * Ручная перегенерация производных поста (Н8 пост-ревью 2026-11-23).
 *
 * До этого `RegeneratePreviewsJob` не диспатчился ниоткуда — мёртвый код.
 * Команда даёт оператору/админу точку входа без отдельного UI: ставит job
 * в очередь `images`, дальше всё делает обычный processing-пайплайн.
 */
final class RegeneratePreviews extends Command
{
    protected $signature = 'media:regenerate-previews {post : ULID поста}';

    protected $description = 'Перегенерировать превью, sample и кадры поста через очередь';

    public function handle(): int
    {
        $ulid = (string) $this->argument('post');
        $post = Post::query()->where('ulid', $ulid)->first();

        if ($post === null) {
            $this->error("Пост {$ulid} не найден.");

            return self::FAILURE;
        }

        RegeneratePreviewsJob::dispatch($post->id);

        $this->info("Перегенерация поставлена в очередь: пост {$ulid} (id {$post->id}).");

        return self::SUCCESS;
    }
}
