<?php

namespace Database\Factories;

use App\Models\TagSubscription;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TagSubscription>
 */
class TagSubscriptionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->unique()->words(2, true),
            'tag_query' => '1girl solo',
            'cached_post_ids' => null,
            'is_visible_on_profile' => false,
        ];
    }
}
