<?php

namespace Tests\Feature;

use App\Models\Artwork;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Catalogue search uses the artworks FULLTEXT index. InnoDB only indexes committed rows, so
 * these tests commit their artworks (DatabaseTruncation on that table only) instead of using
 * the RefreshDatabase transaction, and clear them again afterwards.
 */
class CatalogueSearchTest extends TestCase
{
    use DatabaseTruncation;

    protected $tablesToTruncate = ['artworks'];

    protected function setUp(): void
    {
        parent::setUp();

        Artwork::factory()->create(['pictufy_id' => 4100001, 'title' => 'Seascape at Dawn', 'keywords' => 'water boat']);
        Artwork::factory()->create(['pictufy_id' => 4100002, 'title' => 'Quiet Harbour', 'artist' => 'Anna Seaborn', 'keywords' => 'boat']);
        Artwork::factory()->create(['pictufy_id' => 4100003, 'title' => 'Red Field', 'keywords' => 'poppies summer sea']);
        Artwork::factory()->create(['pictufy_id' => 4100004, 'title' => 'Overseas Letters', 'keywords' => 'paper']);
        Artwork::factory()->create(['pictufy_id' => 4100005, 'title' => 'Blue Abstract', 'keywords' => 'shapes']);
    }

    protected function tearDown(): void
    {
        DB::table('artworks')->delete(); // committed rows would leak into RefreshDatabase tests

        parent::tearDown();
    }

    private function search(string $term): array
    {
        $response = $this->getJson('/fetch-artworks?search='.urlencode($term))->assertOk();

        $ids = array_column($response->json('artworks'), 'pictufy_id');
        sort($ids);

        return $ids;
    }

    public function test_each_word_matches_the_start_of_a_word_in_the_title_artist_or_keywords(): void
    {
        // Seascape (title), Seaborn (artist), sea (keywords); not the middle of "Overseas"
        $this->assertSame([4100001, 4100002, 4100003], $this->search('sea'));
        $this->assertSame([4100005], $this->search('ABSTRACT'));
    }

    public function test_every_word_of_the_search_is_required(): void
    {
        $this->assertSame([4100001, 4100002], $this->search('boat sea'));
        $this->assertSame([4100001], $this->search('seascape, dawn!'));
    }

    public function test_a_number_also_matches_the_pictufy_id(): void
    {
        $this->assertSame([4100004], $this->search('4100004'));
    }

    public function test_a_search_without_any_indexable_word_finds_nothing(): void
    {
        $this->assertSame([], $this->search('at of'));
        $this->assertSame([4100003], $this->search('the red'));
    }
}
