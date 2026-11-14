<?php

namespace Database\Factories;

use App\Models\AnalyticsDailyAggregate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AnalyticsDailyAggregate>
 */
class AnalyticsDailyAggregateFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'date' => today(),
            'metric' => 'posts_created',
            'dimension' => '',
            'value' => fake()->numberBetween(0, 100),
        ];
    }
}
