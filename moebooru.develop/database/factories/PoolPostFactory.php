<?php

namespace Database\Factories;

use App\Models\Pool;
use App\Models\PoolPost;
use App\Models\Post;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<PoolPost>
 */
class PoolPostFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'pool_id' => Pool::factory(),
            'post_id' => Post::factory(),
            'sequence' => 0,
        ];
    }
}
