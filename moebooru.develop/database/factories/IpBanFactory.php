<?php

namespace Database\Factories;

use App\Models\IpBan;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IpBan>
 */
class IpBanFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'ip_addr' => fake()->unique()->ipv4(),
            'reason' => fake()->sentence(),
            'expires_at' => null,
            'banned_by' => User::factory(),
            'created_at' => now(),
        ];
    }
}
