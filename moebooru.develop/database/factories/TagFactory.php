<?php

namespace Database\Factories;

use App\Models\Tag;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<Tag>
 */
class TagFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $name = fake()->unique()->word();

        return [
            'name' => Str::lower($name),
            'slug' => Str::slug($name),
            'category' => Tag::CATEGORY_GENERAL,
            'post_count' => 0,
            'safe_post_count' => 0,
            'cached_related' => null,
            'cached_related_expires_at' => null,
            'is_ambiguous' => false,
        ];
    }

    /**
     * Тег нужной категории (ADR-0010: general|artist|copyright|character|meta).
     */
    public function category(string $category): static
    {
        return $this->state(fn (): array => ['category' => $category]);
    }
}
