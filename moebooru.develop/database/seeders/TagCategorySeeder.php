<?php

namespace Database\Seeders;

use App\Models\Tag;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Канонический набор тегов по каждой категории (docs/ai-phase-04.md 4.2).
 *
 * Категории тегов — не отдельная таблица, а `CHECK`-констрейнт на `tags.category`
 * (TZ_DEVELOPER.md 4.3), поэтому сидер наполняет БД тегами всех пяти категорий,
 * чтобы локальная разработка и тесты видели каждую категорию.
 *
 * Идемпотентен: повторный запуск не создаёт дубликатов.
 */
class TagCategorySeeder extends Seeder
{
    /**
     * Категория → канонические теги (имена в БД — нижний регистр, `_`; ADR-0010).
     *
     * @var array<string, list<string>>
     */
    public const TAGS = [
        Tag::CATEGORY_GENERAL => ['1girl', 'solo', 'long_hair', 'cat_ears'],
        Tag::CATEGORY_ARTIST => ['sample_artist', 'another_artist'],
        Tag::CATEGORY_COPYRIGHT => ['original', 'touhou'],
        Tag::CATEGORY_CHARACTER => ['hakurei_reimu'],
        Tag::CATEGORY_META => ['highres', 'absurdres'],
    ];

    public function run(): void
    {
        foreach (self::TAGS as $category => $names) {
            foreach ($names as $name) {
                Tag::query()->updateOrCreate(
                    ['name' => $name],
                    [
                        'slug' => Str::slug($name),
                        'category' => $category,
                    ],
                );
            }
        }
    }
}
