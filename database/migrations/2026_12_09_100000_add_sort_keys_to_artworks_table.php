<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index-friendly sort keys and covering indexes for the catalogue listings (BuildsArtworkQueries).
 *
 * The old ORDER BY "rank IS NULL, rank" could not use an index, so every listing page read and
 * sorted the whole catalogue. Each sort key is a stored generated column, kept up to date by the
 * database whenever the rank or grade changes: ranked artworks first by rank, then the rest by
 * grade (best first). 4294967296 is above any unsigned int rank, and 255 - grade fits in 8 bits.
 *
 * Each order gets one index: the sort key and id, followed by every column the sidebar filters
 * on. The ids of a page are then read from the index alone (BuildsArtworkQueries::paginateArtworks),
 * so a sparse filter (e.g. one colour) deep in infinite scroll skips rows without reading them.
 *
 * Adding stored columns rebuilds the artworks table once: run it at a quiet hour.
 */
return new class () extends Migration {
    private const KEYS = [
        'recommended_sort' => 'recommended_rank',
        'trending_sort' => 'trending_rank',
        'best_seller_sort' => 'best_seller_rank',
    ];

    /** Index name => leading sort column. */
    private const INDEXES = [
        'artworks_catalogue_recommended_index' => 'recommended_sort',
        'artworks_catalogue_trending_index' => 'trending_sort',
        'artworks_catalogue_best_seller_index' => 'best_seller_sort',
        'artworks_catalogue_published_index' => 'artwork_published_at', // recently added / oldest first
    ];

    /** Everything BuildsArtworkQueries filters on (MySQL allows 16 columns per index: this makes 15). */
    private const FILTER_COLUMNS = [
        'grade', 'category_id', 'geometry',
        'has_red', 'has_orange', 'has_yellow', 'has_green', 'has_turquoise', 'has_blue', 'has_lilac', 'has_pink',
        'is_highkey', 'is_lowkey',
    ];

    public function up(): void
    {
        Schema::table('artworks', function (Blueprint $table) {
            foreach (self::KEYS as $key => $rank) {
                $table->unsignedBigInteger($key)
                    ->storedAs("IF({$rank} IS NULL, 4294967296 + 255 - grade, {$rank})");
            }
        });

        Schema::table('artworks', function (Blueprint $table) {
            foreach (self::INDEXES as $name => $sortColumn) {
                $table->index([$sortColumn, 'id', ...self::FILTER_COLUMNS], $name);
            }
        });
    }

    public function down(): void
    {
        Schema::table('artworks', function (Blueprint $table) {
            foreach (array_keys(self::INDEXES) as $name) {
                $table->dropIndex($name);
            }

            $table->dropColumn(array_keys(self::KEYS));
        });
    }
};
