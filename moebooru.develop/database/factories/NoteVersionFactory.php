<?php

namespace Database\Factories;

use App\Models\Note;
use App\Models\NoteVersion;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<NoteVersion>
 */
class NoteVersionFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'note_id' => Note::factory(),
            'version' => 1,
            'user_id' => User::factory(),
            'geometry' => ['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.15],
            'body' => fake()->sentence(),
            'ip_addr' => fake()->ipv4(),
            'created_at' => now(),
        ];
    }
}
