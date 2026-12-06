<?php

namespace Database\Factories;

use App\Models\Artwork;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Catalogue artworks for tests (the real ones are synced from Pictufy).
 *
 * @extends Factory<Artwork>
 */
class ArtworkFactory extends Factory
{
    protected $model = Artwork::class;

    public function definition(): array
    {
        return [
            'pictufy_id' => $this->faker->unique()->numberBetween(1_000_000, 9_999_999),
            'title' => 'Untitled '.$this->faker->unique()->numerify('####'),
            'artist' => 'Test Artist',
            'artist_id' => 500,
            'category' => 'Abstract',
            'category_id' => 10,
            'keywords' => 'test',
            'geometry' => 'vertical',
            'width' => 800,
            'height' => 1000,
            'grade' => 1,
            'img_thumb' => 'https://example.test/thumb.jpg',
            'img_medium' => 'https://example.test/medium.jpg',
            'img_high' => 'https://example.test/high.jpg',
            'artwork_published_at' => now(),
        ];
    }
}
