<?php

namespace Database\Factories;

use App\Models\History;
use App\Models\HistoryChange;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<HistoryChange>
 */
class HistoryChangeFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'history_id' => History::factory(),
            'column_name' => 'name',
            'remote_id' => null,
            'table_name' => 'users',
            'value' => fake()->name(),
            'previous_id' => null,
            'value_array' => null,
            'created_at' => now(),
        ];
    }
}
