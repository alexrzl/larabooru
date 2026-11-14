<?php

namespace Database\Factories;

use App\Models\Dmail;
use App\Models\DmailThread;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Dmail>
 */
class DmailFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'thread_id' => DmailThread::factory(),
            'from_id' => User::factory(),
            'to_id' => User::factory(),
            'body' => fake()->paragraph(),
            'has_seen' => false,
            'created_at' => now(),
        ];
    }

    /**
     * Прочитанное сообщение.
     */
    public function seen(): static
    {
        return $this->state(fn (): array => ['has_seen' => true]);
    }
}
