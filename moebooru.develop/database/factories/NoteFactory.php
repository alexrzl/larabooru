<?php

namespace Database\Factories;

use App\Models\Note;
use App\Models\Post;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Note>
 */
class NoteFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'post_id' => Post::factory(),
            'user_id' => User::factory(),
            'version' => 1,
            'is_active' => true,
            'type' => Note::TYPE_RECTANGLE,
            'geometry' => ['x' => 0.1, 'y' => 0.2, 'w' => 0.3, 'h' => 0.15],
            'body' => fake()->sentence(),
        ];
    }

    /**
     * Заметка-ссылка (формат 7.3: `from`/`to`).
     */
    public function link(): static
    {
        return $this->state(fn (): array => [
            'type' => Note::TYPE_LINK,
            'geometry' => ['from' => [0.1, 0.2], 'to' => [0.4, 0.5]],
        ]);
    }
}
