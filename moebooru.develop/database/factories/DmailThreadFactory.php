<?php

namespace Database\Factories;

use App\Models\DmailThread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DmailThread>
 */
class DmailThreadFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'subject' => fake()->sentence(3),
            'creator_id' => User::factory(),
            'created_at' => now(),
        ];
    }
}
