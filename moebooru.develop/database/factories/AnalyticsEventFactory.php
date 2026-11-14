<?php

namespace Database\Factories;

use App\Models\AnalyticsEvent;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnalyticsEvent>
 */
class AnalyticsEventFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'event_type' => 'post.view',
            'user_id' => null,
            'session_hash' => fake()->sha256(),
            'subject_type' => null,
            'subject_id' => null,
            'properties' => null,
            'ip_hash' => fake()->sha256(),
            'created_at' => now(),
        ];
    }
}
