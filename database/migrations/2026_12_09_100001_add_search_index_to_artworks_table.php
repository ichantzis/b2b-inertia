<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * FULLTEXT index for the catalogue search (BuildsArtworkQueries), which used LIKE '%term%'
 * on three columns and so read the whole catalogue for every search.
 *
 * The first FULLTEXT index rebuilds the artworks table once: run it at a quiet hour.
 */
return new class () extends Migration {
    public function up(): void
    {
        Schema::table('artworks', function (Blueprint $table) {
            $table->fullText(['title', 'artist', 'keywords']);
        });
    }

    public function down(): void
    {
        Schema::table('artworks', function (Blueprint $table) {
            $table->dropFullText(['title', 'artist', 'keywords']);
        });
    }
};
