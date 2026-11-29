<?php

namespace App\Services\Tags;

use App\Models\Post;
use App\Models\Tag;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Теги для сайдбара (4.5, вынесено из `PostController` и `HandleInertiaRequests`).
 *
 * Два блока:
 * - `page()` — теги постов текущей страницы (сгруппированы по категориям,
 *   порядок copyright → character → artist → general → meta);
 * - `popular()` — «популярные за всё время» (включается `sidebar_tags_popular`).
 *
 * Ссылки (`only_href`/`include_href`/`exclude_href`) **не считаются**: клиент
 * (`SidebarTags.svelte`) собирает URL сам из `page.props.filters` и локального
 * отбора — иначе при быстрых кликах терялся предыдущий тег (F5). Сервер отдаёт
 * только состояние (`selected`/`excluded`) и счётчики.
 */
final class SidebarTagsBuilder
{
    /** Порядок групп в сайдбаре (согласовано 2026-11-27). */
    private const GROUP_ORDER = [
        Tag::CATEGORY_COPYRIGHT,
        Tag::CATEGORY_CHARACTER,
        Tag::CATEGORY_ARTIST,
        Tag::CATEGORY_GENERAL,
        Tag::CATEGORY_META,
    ];

    private const POPULAR_LIMIT = 30;

    /**
     * @param  list<string>  $names  теги постов страницы (с повторами)
     * @param  list<string>  $selectedTags  текущий отбор (`alpha`, `-beta`)
     * @param  bool  $globalCounts  считать по всем постам (страница поста), иначе — частота на странице
     * @return list<array{category: string, label: string, tags: list<array<string, mixed>>}>
     */
    public function page(array $names, array $selectedTags = [], bool $globalCounts = false, ?User $user = null): array
    {
        $counts = array_count_values($names);

        $byCategory = [];

        if ($counts !== []) {
            $tags = Tag::query()
                ->whereIn('name', array_keys($counts))
                ->where('is_disabled', false)
                // Для страницы поста — живой счётчик по всем постам.
                // Гостю считаем только `safe`-посты (готовый `safe_post_count`).
                ->when($globalCounts && $user !== null, static fn (Builder $builder): Builder => $builder->withCount('posts'))
                ->get(['name', 'slug', 'category', 'post_count', 'safe_post_count']);

            foreach ($tags as $tag) {
                $name = (string) $tag->name;

                $byCategory[(string) $tag->category][] = [
                    'name' => $name,
                    'slug' => (string) $tag->slug,
                    'category' => (string) $tag->category,
                    // $globalCounts — статистика по всем постам, иначе частота на странице.
                    'count' => $globalCounts
                        ? (int) ($user === null ? $tag->safe_post_count : ($tag->posts_count ?? $tag->post_count))
                        : (int) ($counts[$name] ?? 0),
                    ...$this->state($name, $selectedTags),
                ];
            }
        }

        // Исключённые теги по определению отсутствуют в выдаче, но остаются
        // в сайдбаре — иначе «−» было бы необратимым (согласовано 2026-11-27).
        foreach ($this->excludedTagNames($selectedTags) as $name) {
            if (isset($counts[$name])) {
                continue;
            }

            $tag = Tag::query()
                ->where('name', $name)
                ->where('is_disabled', false)
                ->first(['name', 'slug', 'category', 'post_count']);

            if ($tag === null) {
                continue;
            }

            $byCategory[(string) $tag->category][] = [
                'name' => (string) $tag->name,
                'slug' => (string) $tag->slug,
                'category' => (string) $tag->category,
                'count' => (int) $tag->post_count,
                ...$this->state((string) $tag->name, $selectedTags),
            ];
        }

        $groups = [];

        foreach (self::GROUP_ORDER as $category) {
            $group = $byCategory[$category] ?? [];

            if ($group === []) {
                continue;
            }

            usort($group, static fn (array $a, array $b): int => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

            $groups[] = [
                'category' => $category,
                'label' => (string) __('common.tag_category.'.$category),
                'tags' => $group,
            ];
        }

        return $groups;
    }

    /**
     * «Популярные за всё время»: гостю — по `safe_post_count` (он видит только safe).
     *
     * @param  list<string>  $selectedTags
     * @return list<array<string, mixed>>
     */
    public function popular(array $selectedTags = [], ?User $user = null): array
    {
        /** @var list<array<string, mixed>> $popular */
        $popular = Tag::query()
            ->where('is_disabled', false)
            ->orderByDesc($user === null ? 'safe_post_count' : 'post_count')
            ->orderBy('name')
            ->limit(self::POPULAR_LIMIT)
            ->get(['name', 'slug', 'category', 'post_count', 'safe_post_count'])
            ->map(fn (Tag $tag): array => [
                'name' => (string) $tag->name,
                'slug' => (string) $tag->slug,
                'category' => (string) $tag->category,
                'count' => $user === null
                    ? (int) $tag->safe_post_count
                    : (int) $tag->post_count,
                ...$this->state((string) $tag->name, $selectedTags),
            ])
            ->all();

        return $popular;
    }

    /**
     * @param  Collection<int, Post>  $posts
     * @return list<string>
     */
    public function namesFromPosts(Collection $posts): array
    {
        $names = [];

        foreach ($posts as $post) {
            foreach (($post->tags_array ?? []) as $name) {
                $names[] = (string) $name;
            }
        }

        return $names;
    }

    /**
     * Состояние тега в текущем отборе (без построения URL — это делает клиент).
     *
     * @param  list<string>  $selectedTags
     * @return array{selected: bool, excluded: bool}
     */
    private function state(string $name, array $selectedTags): array
    {
        $normalized = $this->normalize($name);
        $parsed = $this->splitSelection($selectedTags);

        return [
            'selected' => in_array($normalized, $parsed['positive'], true),
            'excluded' => in_array($normalized, $parsed['negative'], true),
        ];
    }

    /**
     * Имена исключённых тегов из строки отбора (`alpha -beta` → `['beta']`).
     *
     * @param  list<string>  $selectedTags
     * @return list<string>
     */
    private function excludedTagNames(array $selectedTags): array
    {
        return $this->splitSelection($selectedTags)['negative'];
    }

    /**
     * @param  list<string>  $selectedTags
     * @return array{positive: list<string>, negative: list<string>}
     */
    private function splitSelection(array $selectedTags): array
    {
        $positive = [];
        $negative = [];

        foreach ($selectedTags as $raw) {
            $value = $this->normalize((string) $raw);

            if ($value === '') {
                continue;
            }

            if (str_starts_with($value, '-')) {
                $negative[] = ltrim($value, '-');
            } else {
                $positive[] = $value;
            }
        }

        return [
            'positive' => array_values(array_unique($positive)),
            'negative' => array_values(array_unique($negative)),
        ];
    }

    private function normalize(string $value): string
    {
        return str_replace(' ', '_', ltrim(trim(mb_strtolower($value)), '+'));
    }
}
