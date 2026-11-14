<?php

namespace Database\Factories;

use App\Models\IpLog;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<IpLog>
 */
class IpLogFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'ip_addr' => fake()->ipv4(),
            'created_at' => now(),
        ];
    }
}
