<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use App\Services\PictufyService;
use App\Models\Category;
use App\Models\Artist;
use App\Models\Collection;
use App\Models\ArtworkList;
use App\Models\Artwork;
use App\Models\CollectionCategory;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class SyncPictufyData extends Command
{
    /**
     * The name and signature of the console command.
     * --fresh              : Truncate tables before starting (Clean slate)
     * --skip-artworks      : Skip the heavy artwork sync
     * --recent             : Sync only recommended/recent (controlled by logic)
     * --start-page=1       : Start syncing from a specific page (useful for resuming)
     * --limit=             : Stop after syncing N items (optional)
     * --lists-only         : Only add/update/delete lists (fast, no artwork contents). Used by the dashboard "Sync Lists" button.
     */
    protected $signature = 'pictufy:sync-all 
                            {--fresh} 
                            {--skip-artworks} 
                            {--recent}
                            {--start-page=1}
                            {--limit=}
                            {--update-metadata}
                            {--update-artists}
                            {--update-categories}
                            {--update-collections}
                            {--update-lists}
                            {--lists-only}
                            {--prune-low-grade}';

    protected $description = 'Syncs all data from Pictufy API. Handles large datasets with memory optimization.';

    public $timeout = 3600;
    
    protected $pictufy;

    public function __construct(PictufyService $pictufy)
    {
        parent::__construct();
        $this->pictufy = $pictufy;
    }

    public function handle()
    {
        // Γρήγορη ενημέρωση μόνο των λιστών (χωρίς περιεχόμενα) — καλείται συγχρονικά από το dashboard
        if ($this->option('lists-only')) {
            return $this->syncLists() ? self::SUCCESS : self::FAILURE;
        }

        // 1. MEMORY OPTIMIZATION FOR LARGE DATASETS
        ini_set('memory_limit', '1024M');
        DB::disableQueryLog(); // Critical for 300k inserts

        $start = microtime(true);

        // --- 1. CLEANUP JOB (Αν ζητήθηκε διαγραφή των grade 0) ---
        if ($this->option('prune-low-grade')) {
            $this->pruneLowGradeArtworks();
            // Αν θέλουμε να τρέξει μόνο αυτό και να σταματήσει, μπορούμε να κάνουμε return.
            // Αλλά συνήθως το τρέχουμε συνδυαστικά, οπότε συνεχίζουμε.
        }

        // --- HANDLE PARTIAL UPDATES ---
        if ($this->option('update-metadata')) {
            $this->syncMetadata();
            return;
        }
        if ($this->option('update-categories')) {
            $this->syncCategories();
            return;
        }
        if ($this->option('update-artists')) {
            $this->syncArtists();
            return;
        }
        if ($this->option('update-collections')) {
            $this->syncCollections();
            $this->syncCollectionContents();
            return;
        }
        if ($this->option('update-lists')) {
            $this->syncLists();
            $this->syncListContents();
            return;
        }

        // --- FRESH START ---
        if ($this->option('fresh')) {
            if ($this->confirm('This will TRUNCATE ALL artwork tables. Are you sure?')) {
                $this->truncateTables();
            }
        }

        $this->info('Starting Pictufy Sync...');

        // 2. SYNC METADATA (Always needed for relationships)
        // Skip this if we are just resuming artworks via --start-page > 1 to save time
        if ($this->option('start-page') == 1) {
            $this->syncMetadata();
        } else {
            $this->info('Skipping metadata sync because start-page > 1.');
        }

        // 3. SYNC ARTWORKS
        if (!$this->option('skip-artworks')) {
            $startPage = (int) $this->option('start-page');
            $limit = $this->option('limit') ? (int) $this->option('limit') : 300000; // Default max 300k

            // Mode selection
            $order = $this->option('recent') ? 'recently_added' : 'recommended';

            $this->info("Syncing Artworks... (Order: $order, Start Page: $startPage)");

            $this->syncArtworks($order, $limit, $startPage);

            // 4. SYNC RELATIONSHIPS
            // Only sync relationships if we finished properly or if requested.
            // Note: This iterates local DB, so it's safe to run even after partial syncs.
            $this->info('Updating List and Collection contents...');
            $this->syncListContents();
            $this->syncCollectionContents();
        }

        $duration = round((microtime(true) - $start) / 60, 2);
        $this->info("Sync completed in {$duration} minutes.");
    }

    private function pruneLowGradeArtworks()
    {
        $this->info('Pruning artworks with Grade < 1 (Quality Control)...');

        // Σβήνουμε όσα έχουν grade 0 ή NULL
        $deleted = Artwork::where('grade', '<', 1)
            ->orWhereNull('grade')
            ->delete();

        $this->info("Deleted $deleted low-grade artworks from database.");
    }

    private function truncateTables()
    {
        $this->info('Truncating tables...');
        DB::statement('SET FOREIGN_KEY_CHECKS=0;');
        Artwork::truncate();
        Artist::truncate();
        Category::truncate();
        Collection::truncate();
        ArtworkList::truncate();
        DB::table('artwork_collection')->truncate();
        DB::table('artwork_artwork_list')->truncate();
        DB::statement('SET FOREIGN_KEY_CHECKS=1;');
    }

    private function syncMetadata()
    {
        $this->syncCategories();
        $this->syncArtists(); // Fetches "Featured" artists
        $this->syncLists();
        $this->syncCollections();
    }

    private function syncCategories()
    {
        $this->info('Syncing Categories...');
        $response = $this->pictufy->getCategories();
        $items = $response['items'] ?? [];

        foreach ($items as $section => $categories) {
            foreach ($categories as $cat) {
                Category::updateOrCreate(
                    ['pictufy_id' => $cat['category_id']],
                    [
                        'name' => html_entity_decode($cat['category_name']),
                        'slug' => Str::slug(html_entity_decode($cat['category_name'])),
                        'parent_slug' => $section
                    ]
                );
            }
        }
        $this->info('Categories synced.');
    }

    private function syncArtists()
    {
        $this->info('Syncing Featured Artists...');
        $response = $this->pictufy->getArtists(['order' => 'trending']);
        $items = $response['items'] ?? [];

        $bar = $this->output->createProgressBar(count($items));
        $bar->start();

        foreach ($items as $item) {
            Artist::updateOrCreate(
                ['pictufy_id' => $item['artist_id']],
                [
                    'username' => $item['username'] ?? null,
                    'name' => html_entity_decode($item['name']),
                    // 'biography' => $item['biography_text'] ?? null, // Biography removed to avoid overwriting lazy-loaded data
                    'profile_picture' => $item['profile_picture'] ?? null,
                    'country' => $item['country'] ?? null,
                    'artist_type' => $item['artist_type'] ?? null,
                    'artwork_count' => $item['artworks'] ?? 0,
                ]
            );
            $bar->advance();
        }
        $bar->finish();
        $this->newLine();
    }

    /**
     * @return bool false αν το API απέτυχε ή δεν επέστρεψε λίστες (δεν έγινε διαγραφή)
     */
    private function syncLists(): bool
    {
        $this->info('Syncing Lists...');

        // 1. Φέρνουμε ΟΛΕΣ τις λίστες από το API, σελίδα-σελίδα.
        // Σταματάμε όταν μια σελίδα έρθει άδεια ή δεν φέρει νέα IDs
        // (προστασία αν το endpoint αγνοεί το paging). Δεν σταματάμε όταν
        // μια σελίδα έχει < per_page, γιατί το API μπορεί να κόβει το per_page.
        $items = [];
        $fetchFailed = false;
        $maxPages = 50;

        for ($page = 1; $page <= $maxPages; $page++) {
            $response = $this->pictufy->getLists(['page' => $page, 'per_page' => 100]);

            if ($this->responseFailed($response)) {
                $fetchFailed = true;
                break;
            }

            $pageItems = $response['items'] ?? [];
            $newIds = 0;

            foreach ($pageItems as $item) {
                if (empty($item['list_id'])) {
                    continue;
                }
                $id = (string) $item['list_id'];
                if (!isset($items[$id])) {
                    $items[$id] = $item;
                    $newIds++;
                }
            }

            if ($newIds === 0) {
                break;
            }
        }

        // 2. Δημιουργία / ενημέρωση
        foreach ($items as $id => $item) {
            ArtworkList::updateOrCreate(
                ['pictufy_id' => $id],
                [
                    'name' => html_entity_decode($item['name']),
                    'slug' => $item['slug'] ?? Str::slug($item['name']),
                    'cover' => $item['cover'] ?? null,
                    'description' => $item['description'] ?? null,
                    'last_change' => $item['last_change'] ?? null,
                ]
            );
        }

        // 3. Διαγραφή λιστών που δεν υπάρχουν πλέον στο Pictufy.
        // Ποτέ αν το API απέτυχε ή δεν επέστρεψε τίποτα, για να μη σβηστούν όλες οι λίστες.
        $ok = !$fetchFailed && !empty($items);

        if (!$ok) {
            $reason = $fetchFailed ? 'the API request failed' : 'the API returned no lists';
            $this->warn("Skipping removal of deleted lists because {$reason}.");
            Log::warning("pictufy:sync-all skipped list pruning because {$reason}.");
        } else {
            $removed = ArtworkList::whereNotIn('pictufy_id', array_map('strval', array_keys($items)))->get();

            // Model delete() (όχι query delete) ώστε να τρέξει το deleting event (καθαρισμός αρχείων/pivot)
            $removed->each->delete();

            if ($removed->isNotEmpty()) {
                $this->info("Removed {$removed->count()} list(s): " . $removed->pluck('name')->implode(', '));
            }
        }

        // Ανανέωση της cache του μενού ώστε οι αλλαγές να φανούν αμέσως
        Cache::forget('global_menu_data');

        $this->info('Lists synced (' . count($items) . ' from API).');

        return $ok;
    }

    /**
     * Το PictufyService::request() επιστρέφει status.code = HTTP status όταν το request αποτύχει.
     */
    private function responseFailed($response): bool
    {
        $code = $response['status']['code'] ?? null;

        return !is_array($response) || (is_numeric($code) && (int) $code >= 400);
    }

    private function syncCollections()
    {
        $this->info('Syncing Collections & Categories...');
        $response = $this->pictufy->getCollections();
        $groups = $response['items'] ?? [];

        foreach ($groups as $group) {
            // 1. Create/Update Collection Category
            $categoryId = $group['category_id'] ?? null;
            $categoryName = $group['category_name'] ?? 'General';

            if (!$categoryId) continue;

            $colCategory = CollectionCategory::updateOrCreate(
                ['pictufy_id' => $categoryId],
                [
                    'name' => html_entity_decode($categoryName),
                    'slug' => Str::slug(html_entity_decode($categoryName))
                ]
            );

            // 2. Process Collections inside this Category
            if (isset($group['collections']) && is_array($group['collections'])) {
                foreach ($group['collections'] as $item) {
                    if (empty($item['id'])) continue;

                    $name = $item['name'] ?? 'Untitled';
                    $slug = !empty($item['url'])
                        ? basename(parse_url($item['url'], PHP_URL_PATH))
                        : Str::slug($name);

                    // Update Collection itself
                    $collection = Collection::updateOrCreate(
                        ['pictufy_id' => (string) $item['id']],
                        [
                            'name' => html_entity_decode($name),
                            'slug' => $slug ?: 'collection-' . $item['id'],
                            'thumb' => $item['thumb'] ?? null,
                            'description' => $item['description'] ?? null,
                            'artwork_count' => $item['artworks'] ?? 0,
                            // Αφαιρέσαμε τα category_id/name από εδώ
                        ]
                    );

                    // 3. Attach Collection to Category (Many-to-Many Sync)
                    // syncWithoutDetaching ensures we don't remove it from OTHER categories
                    // simply by processing this one.
                    $colCategory->collections()->syncWithoutDetaching($collection->id);
                }
            }
        }
        $this->info('Collections synced and linked to categories.');
    }

    private function syncArtworks($order, $limit, $startPage)
    {
        $this->info("Syncing Artworks (Grade >= 1)...");

        $page = $startPage;
        $perPage = 100;
        $totalSynced = 0;

        // Approx total for progress bar (291400 based on your file)
        $approxTotal = 292000;
        $remaining = $approxTotal - (($startPage - 1) * $perPage);
        $bar = $this->output->createProgressBar(ceil($remaining / $perPage));
        $bar->start();

        do {
            $response = $this->pictufy->getArtworks([
                'page' => $page,
                'per_page' => $perPage,
                'order' => $order,
                'grade' => 1,
            ]);
            $items = $response['items'] ?? [];

            if (empty($items)) {
                $this->info(" No more items found at page $page.");
                break;
            }

            foreach ($items as $item) {
                $this->saveArtworkData($item);
            }

            $totalSynced += count($items);
            $bar->advance();

            // Log progress every 10 pages so user knows where to resume if it crashes
            if ($page % 10 === 0) {
                // Optional: $this->info("Reached page $page...");
            }

            $page++;

            // Memory Cleanup
            gc_collect_cycles();

            if ($totalSynced >= $limit) break;
        } while (count($items) >= $perPage);

        $bar->finish();
        $this->newLine();
        $this->info("Synced $totalSynced artworks.");
    }

    /**
     * Επαναχρησιμοποιήσιμη μέθοδος για δημιουργία/ενημέρωση ενός Artwork.
     */
    private function saveArtworkData($item)
    {
        if (empty($item['artist_id'])) return null;

        Artist::firstOrCreate(
            ['pictufy_id' => $item['artist_id']],
            [
                'name' => html_entity_decode($item['artist']),
                'slug' => Str::slug($item['artist']),
                'artwork_count' => 1
            ]
        );

        $keywords = $item['keywords']['en'] ?? '';
        if (!empty($keywords) && str_starts_with($keywords, $item['id'] . ',')) {
            $keywords = substr($keywords, strlen($item['id']) + 1);
        }

        $publishedAt = $item['artwork_published'] ?? null;
        if (!$publishedAt || str_starts_with($publishedAt, '1970')) {
            $publishedAt = null;
        }

        $colors = $item['color'] ?? [];

        return Artwork::updateOrCreate(
            ['pictufy_id' => $item['id']],
            [
                'title' => html_entity_decode($item['title']['en'] ?? 'Untitled'),
                'artist' => html_entity_decode($item['artist']),
                'artist_id' => $item['artist_id'],
                'category' => html_entity_decode($item['category']),
                'category_id' => $item['category_id'],
                'keywords' => $keywords,
                'geometry' => $item['geometry'],
                'width' => $item['width'],
                'height' => $item['height'],
                'grade' => $item['grade'] ?? 0,
                'img_thumb' => $item['urls']['img_thumb'] ?? null,
                'img_medium' => $item['urls']['img_medium'] ?? null,
                'img_high' => $item['urls']['img_high'] ?? null,
                'has_red' => $colors['red'] ?? false,
                'has_orange' => $colors['orange'] ?? false,
                'has_yellow' => $colors['yellow'] ?? false,
                'has_green' => $colors['green'] ?? false,
                'has_turquoise' => $colors['turquoise'] ?? false,
                'has_blue' => $colors['blue'] ?? false,
                'has_lilac' => $colors['lilac'] ?? false,
                'has_pink' => $colors['pink'] ?? false,
                'is_highkey' => $colors['highkey'] ?? false,
                'is_lowkey' => $colors['lowkey'] ?? false,
                'artwork_published_at' => $publishedAt,
            ]
        );
    }

    private function syncListContents()
    {
        $this->info('Mapping Artworks to Lists (with dynamic creation)...');
        $lists = ArtworkList::all();
        $bar = $this->output->createProgressBar($lists->count());
        $bar->start();

        foreach ($lists as $list) {
            $page = 1;
            $syncedLocalIds = []; // Πίνακας για να κρατήσουμε ΟΛΑ τα local IDs αυτής της λίστας
            $fetchFailed = false;

            do {
                $response = $this->pictufy->getArtworks([
                    'list_id' => $list->pictufy_id,
                    'page' => $page,
                    'per_page' => 100
                ]);

                // Αν το request απέτυχε, δεν κάνουμε sync για να μην αδειάσει η λίστα λόγω προσωρινού σφάλματος
                if ($this->responseFailed($response)) {
                    $fetchFailed = true;
                    break;
                }

                $items = $response['items'] ?? [];
                if (empty($items)) break;

                foreach ($items as $item) {
                    // Δημιουργεί ή ενημερώνει το έργο τέχνης απευθείας από τα δεδομένα της λίστας
                    $artwork = $this->saveArtworkData($item);

                    if ($artwork) {
                        $syncedLocalIds[] = $artwork->id;
                    }
                }
                $page++;
            } while (count($items) >= 100);

            if ($fetchFailed) {
                $this->newLine();
                $this->warn("Skipping contents of list '{$list->name}' because the API request failed.");
                $bar->advance();
                continue;
            }

            // Το sync() (αντί για syncWithoutDetaching) εγγυάται ότι η τοπική λίστα
            // θα έχει ΑΚΡΙΒΩΣ τα ίδια στοιχεία με το API. Όσα αφαιρέθηκαν στο API, διαγράφονται και εδώ.
            $list->artworks()->sync($syncedLocalIds);

            $bar->advance();
            gc_collect_cycles();
        }
        $bar->finish();
        $this->newLine();
    }

    private function syncCollectionContents()
    {
        $this->info('Mapping Artworks to Collections (Optimized)...');

        // 1. Ζητάμε όλες τις συλλογές ΜΑΖΙ με τα artwork_ids (with_ids=1)
        // Αυτό το request μπορεί να πάρει ώρα (~30s), οπότε αυξάνουμε το timeout αν χρειάζεται
        $this->info('Fetching collection structures with artwork IDs from API...');

        try {
            $response = $this->pictufy->getCollections(['with_ids' => 1]);
        } catch (\Exception $e) {
            $this->error('Failed to fetch collections with IDs: ' . $e->getMessage());
            return;
        }

        $groups = $response['items'] ?? [];
        $totalMappings = 0;

        // 2. Προετοιμασία: Φέρνουμε όλα τα Collection IDs από τη βάση για να αποφύγουμε queries στο loop
        // Key: pictufy_id, Value: local_db_id
        $localCollections = Collection::pluck('id', 'pictufy_id')->toArray();

        // 3. Προετοιμασία: Φέρνουμε όλα τα Artwork IDs (Pictufy ID -> Local ID)
        // Για να κάνουμε map τα IDs του API στα δικά μας
        $localArtworks = DB::table('artworks')->pluck('id', 'pictufy_id')->toArray();

        $this->info('Processing relationships...');
        $bar = $this->output->createProgressBar(count($groups));
        $bar->start();

        foreach ($groups as $group) {
            if (isset($group['collections']) && is_array($group['collections'])) {
                foreach ($group['collections'] as $item) {
                    $pictufyCollectionId = (string) $item['id'];

                    // Αν δεν έχουμε αυτή τη συλλογή τοπικά, την προσπερνάμε
                    if (!isset($localCollections[$pictufyCollectionId])) {
                        continue;
                    }

                    $localCollectionId = $localCollections[$pictufyCollectionId];
                    $apiArtworkIds = $item['artwork_ids'] ?? [];
                    // Σημείωση: Το API μπορεί να επιστρέφει 'artwork_ids' ή 'artworks' ως array από IDs. 
                    // Στο doc λέει "get all artwork ids". Συνήθως είναι array.

                    if (empty($apiArtworkIds) || !is_array($apiArtworkIds)) {
                        continue;
                    }

                    // Βρίσκουμε ποια από αυτά τα έργα έχουμε εμείς στη βάση μας
                    $localArtworkIds = [];
                    foreach ($apiArtworkIds as $apiArtId) {
                        if (isset($localArtworks[$apiArtId])) {
                            $localArtworkIds[] = $localArtworks[$apiArtId];
                        }
                    }

                    if (!empty($localArtworkIds)) {
                        // Μαζική εισαγωγή στον pivot πίνακα για ταχύτητα
                        $collection = Collection::find($localCollectionId);
                        if ($collection) {
                            $collection->artworks()->syncWithoutDetaching($localArtworkIds);
                            $totalMappings += count($localArtworkIds);
                        }
                    }
                }
            }
            $bar->advance();
        }

        $bar->finish();
        $this->newLine();
        $this->info("Mapped $totalMappings artwork-collection relationships.");
    }
}
