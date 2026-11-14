<?php

namespace Database\Factories;

use App\Models\Artist;
use App\Models\ArtistUrl;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<ArtistUrl>
 */
class ArtistUrlFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        $url = fake()->unique()->url();

        return [
            'artist_id' => Artist::factory(),
            'url' => $url,
            'normalized_url' => $url,
        ];
    }
}
