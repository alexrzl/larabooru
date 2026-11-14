<?php

namespace Database\Factories;

use App\Models\FlaggedPostDetail;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<FlaggedPostDetail>
 */
class FlaggedPostDetailFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'user_id' => User::factory(),
            'reason' => fake()->sentence(),
            'is_resolved' => false,
            'resolved_by' => null,
            'resolved_at' => null,
            'created_at' => now(),
        ];
    }

    /**
     * Разобранная жалоба.
     */
    public function resolved(): static
    {
        return $this->state(fn (): array => [
            'is_resolved' => true,
            'resolved_by' => User::factory(),
            'resolved_at' => now(),
        ]);
    }
}
