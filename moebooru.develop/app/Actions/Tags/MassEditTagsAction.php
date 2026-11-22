<?php

namespace App\Actions\Tags;

use App\Actions\Posts\UpdatePostTagsAction;
use App\Models\Post;
use App\Models\User;
use App\Services\Tags\TagResolverService;

/**
 * Массовое редактирование тегов (TZ_DEVELOPER.md 6.2, AI-Фаза 6).
 *
 * Для каждого поста: `текущие − remove + add`, затем запись через
 * `UpdatePostTagsAction` — поэтому история, счётчики, канонический порядок
 * и `PostTagsUpdated` работают так же, как при обычной правке.
 * Пакетами по 200: длинную транзакцию не держим. Возвращает число постов.
 *
 * @see docs/pseudocode/Tags/MassEditTagsAction.md
 */
final class MassEditTagsAction
{
    public function __construct(
        private readonly TagResolverService $resolver,
        private readonly UpdatePostTagsAction $updateTags,
    ) {}

    /**
     * @param  list<int>  $postIds
     * @param  list<string>  $add
     * @param  list<string>  $remove
     * @return int сколько постов затронуто
     */
    public function execute(User $user, array $postIds, array $add, array $remove): int
    {
        $addNames = $this->resolver->resolve($add);
        $removeNames = array_map($this->resolver->normalizeName(...), $remove);

        $affected = 0;

        foreach (array_chunk(array_values(array_unique($postIds)), 200) as $chunk) {
            Post::query()->whereIn('id', $chunk)->each(function (Post $post) use ($user, $addNames, $removeNames, &$affected): void {
                $current = $post->tags()->pluck('tags.name')->map(static fn (mixed $name): string => (string) $name)->all();

                $next = array_values(array_unique([...array_diff($current, $removeNames), ...$addNames]));

                $this->updateTags->execute($user, $post, $next);

                $affected++;
            });
        }

        return $affected;
    }
}
