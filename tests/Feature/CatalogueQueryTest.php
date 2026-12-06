<?php

namespace Tests\Feature;

use App\Models\Artwork;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

/**
 * The catalogue listings sort on indexed keys, page without a total count, cap the page size,
 * pick related artworks without ORDER BY RAND() and limit concurrent mockup generation.
 */
class CatalogueQueryTest extends TestCase
{
    use RefreshDatabase;

    private function ids(array $artworks): array
    {
        return array_map(fn (Artwork $artwork) => $artwork->pictufy_id, $artworks);
    }

    public function test_artworks_are_listed_by_recommended_rank_then_by_grade(): void
    {
        $second = Artwork::factory()->create(['recommended_rank' => 2, 'grade' => 1]);
        $first = Artwork::factory()->create(['recommended_rank' => 1, 'grade' => 1]);
        $lowGrade = Artwork::factory()->create(['grade' => 3]);
        $highGrade = Artwork::factory()->create(['grade' => 5]);
        Artwork::factory()->create(['grade' => 0]); // unpublished: never listed

        $expected = $this->ids([$first, $second, $highGrade, $lowGrade]);

        $this->get('/artworks')
            ->assertInertia(fn (Assert $page) => $page
                ->component('Artworks')
                ->has('artworks', 4)
                ->where('artworks.0.pictufy_id', $expected[0])
                ->where('artworks.1.pictufy_id', $expected[1])
                ->where('artworks.2.pictufy_id', $expected[2])
                ->where('artworks.3.pictufy_id', $expected[3])
                ->missing('artworks.0.recommended_sort')
                ->where('nextPage', null));
    }

    public function test_trending_lists_ranked_artworks_first_then_the_rest_by_grade(): void
    {
        $later = Artwork::factory()->create(['trending_rank' => 2]);
        $top = Artwork::factory()->create(['trending_rank' => 1]);
        $good = Artwork::factory()->create(['grade' => 4]);
        $fair = Artwork::factory()->create(['grade' => 2]);

        $response = $this->getJson('/fetch-artworks?filters=trending')->assertOk();

        $this->assertSame(
            $this->ids([$top, $later, $good, $fair]),
            array_column($response->json('artworks'), 'pictufy_id')
        );
    }

    public function test_the_page_size_is_capped_and_the_next_page_is_reported_without_a_count(): void
    {
        Artwork::factory()->count(61)->create();

        $this->getJson('/fetch-artworks?per_page=500')
            ->assertOk()
            ->assertJsonCount(60, 'artworks')
            ->assertJsonPath('nextPage', 2);

        $this->getJson('/fetch-artworks?per_page=500&page=2')
            ->assertOk()
            ->assertJsonCount(1, 'artworks')
            ->assertJsonPath('nextPage', null);
    }

    public function test_filters_page_through_the_matching_artworks_in_order(): void
    {
        $lilac = collect([3, 1, 2])->map(fn ($rank) => Artwork::factory()->create(['has_lilac' => true, 'recommended_rank' => $rank]));
        Artwork::factory()->count(4)->create(['has_lilac' => false, 'recommended_rank' => 9]);
        $expected = $this->ids($lilac->sortBy('recommended_rank')->values()->all());

        $first = $this->getJson('/fetch-artworks?filters=lilac&per_page=2')->assertOk();
        $this->assertSame(array_slice($expected, 0, 2), array_column($first->json('artworks'), 'pictufy_id'));
        $first->assertJsonPath('nextPage', 2);

        $second = $this->getJson('/fetch-artworks?filters=lilac&per_page=2&page=2')->assertOk();
        $this->assertSame(array_slice($expected, 2), array_column($second->json('artworks'), 'pictufy_id'));
        $second->assertJsonPath('nextPage', null);

        $this->getJson('/fetch-artworks?filters=lilac&per_page=2&page=3')
            ->assertOk()
            ->assertJsonCount(0, 'artworks')
            ->assertJsonPath('nextPage', null);
    }

    public function test_related_artworks_come_from_the_same_category_and_never_include_the_artwork_itself(): void
    {
        $artwork = Artwork::factory()->create(['category_id' => 10]);
        Artwork::factory()->count(25)->create(['category_id' => 10]);
        Artwork::factory()->count(3)->create(['category_id' => 20]);

        $related = $this->getJson("/artwork/{$artwork->pictufy_id}/related")->assertOk()->json('youMayAlsoLike');

        $this->assertCount(21, $related);
        $this->assertSame([10], array_values(array_unique(array_column($related, 'category_id'))));
        $this->assertNotContains($artwork->id, array_column($related, 'id'));
        $this->assertCount(21, array_unique(array_column($related, 'id')));
    }

    public function test_a_mockup_is_not_generated_while_every_generation_slot_is_busy(): void
    {
        Storage::fake(config('mockups.storage_disk'));
        config(['mockups.max_concurrent' => 1, 'mockups.slot_wait_seconds' => 0]);

        $artwork = Artwork::factory()->create(['geometry' => 'vertical']);
        $busy = Cache::lock('mockup-generate-slot:1', 120);
        $this->assertTrue($busy->get());

        try {
            $this->get("/mockups/{$artwork->pictufy_id}/0-147/thumb")->assertStatus(503);
        } finally {
            $busy->release();
        }

        $this->assertFalse(Storage::disk(config('mockups.storage_disk'))->exists(
            app(\App\Services\MockupService::class)->compositePath($artwork->pictufy_id, '0-147', 'thumb')
        ));
    }
}
