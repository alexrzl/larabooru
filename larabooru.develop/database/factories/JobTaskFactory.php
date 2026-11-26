<?php

namespace Database\Factories;

use App\Models\JobTask;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<JobTask>
 */
class JobTaskFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'type' => 'mass_edit_tags',
            'status' => JobTask::STATUS_PENDING,
            'progress' => 0,
            'data' => null,
            'error_message' => null,
        ];
    }

    /**
     * Упавшая задача.
     */
    public function failed(): static
    {
        return $this->state(fn (): array => [
            'status' => JobTask::STATUS_FAILED,
            'error_message' => 'Что-то пошло не так',
        ]);
    }
}
