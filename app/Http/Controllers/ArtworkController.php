<?php

namespace App\Http\Controllers;

use App\Models\Artwork;
use App\Models\Artist;
use App\Services\MockupService;
use App\Services\SettingsService;
use App\Services\PictufyService;
use App\Traits\BuildsArtworkQueries;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Inertia\Inertia;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

class ArtworkController extends Controller
{
    protected $settings;
    protected $pictufy;

    /** Per-request memo for pictufyData() */
    private ?array $pictufyData = null;

    use BuildsArtworkQueries;

    public function __construct(SettingsService $settings, PictufyService $pictufy)
    {
        $this->settings = $settings;
        $this->pictufy = $pictufy;
    }

    /**
     * Main Shop Page (Equivalent to PictufyController@filteredArtworks)
     */
    public function index(Request $request, $filters = null)
    {
        $query = Artwork::query()->where('grade', '>=', 1); // Only published artworks

        // Apply shared filter logic
        $this->buildFilteredQuery($query, $filters, $request);

        $artworks = $this->paginateArtworks($query, $this->perPage($request))->withQueryString();

        return Inertia::render('Artworks', [
            'artworks' => $artworks->items(),
            'filters' => $filters ? explode('/', $filters) : [],
            'currentSearchTerm' => $request->input('search'),
            'collectionName' => 'Artworks',
            'nextPage' => $artworks->hasMorePages() ? $artworks->currentPage() + 1 : null,
        ]);
    }

    /**
     * Infinite Scroll / Ajax Endpoint (Equivalent to PictufyController@fetchData)
     */
    public function fetchData(Request $request)
    {
        $query = Artwork::query();

        // 1. Handle Contexts (Collection, List, Artist)
        if ($request->has('collection_id')) {
            $query->whereHas('collections', fn($q) => $q->where('collections.pictufy_id', $request->input('collection_id')));
        }
        if ($request->has('list_id')) {
            $query->whereHas('artworkLists', fn($q) => $q->where('artwork_lists.id', $request->input('list_id')));
        }
        if ($request->has('artist_id')) {
            $query->where('artist_id', $request->input('artist_id'));
        }

        // 2. Apply Filters & Search
        $this->buildFilteredQuery($query, $request->input('filters'), $request);

        // 3. Paginate
        $artworks = $this->paginateArtworks($query, $this->perPage($request));

        return response()->json([
            'artworks' => $artworks->items(),
            'nextPage' => $artworks->hasMorePages() ? $artworks->currentPage() + 1 : null,
        ]);
    }

    /**
     * Single Artwork Page (Equivalent to PictufyController@artworkDetails)
     */
    public function show(MockupService $mockups, $id, $slug = null)
    {
        $artwork = Artwork::where('id', $id)->orWhere('pictufy_id', $id)->with('relatedCategory')->firstOrFail();

        // SEO Redirect
        $correctSlug = Str::slug($artwork->title);
        if ($slug !== $correctSlug && $slug !== null) {
            return redirect()->route('artwork.details', ['id' => $artwork->id, 'slug' => $correctSlug], 301);
        }

        // Add artist_username for frontend linking
        $artist = Artist::where('pictufy_id', $artwork->artist_id)->first();
        if ($artist) {
            $artwork->artist_username = $artist->username ?? Str::slug($artist->name);
        }

        // Map 'parent_slug' to 'artwork_type' for the frontend
        if ($artwork->relatedCategory) {
            $artwork->artwork_type = $artwork->relatedCategory->parent_slug;
            // Ensure category_slug is also accessible if needed
            $artwork->category_slug = $artwork->relatedCategory->slug;
        }

        // Settings
        $requireLogin = $this->settings->get('require_login_for_prices', false);
        $pricingConfig = $this->settings->get('pricing_config', []);

        // Υπολογισμός Έκπτωσης Χρήστη (Μέσω της σχέσης pricingTier)
        $userDiscount = 0;
        if (auth()->check()) {
            // Φορτώνουμε τη σχέση για να αποφύγουμε σφάλματα
            $user = auth()->user()->load('pricingTier'); 
            $userDiscount = $user->pricingTier ? $user->pricingTier->discount_percentage : 0;
        }

        return Inertia::render('ArtworkDetails', [
            'artwork' => $artwork,
            'mockups' => $mockups->forArtwork($artwork),
            'requireLoginForPrices' => $requireLogin,
            'pricingConfig' => $pricingConfig,
            'userDiscount' => $userDiscount,
            // Pictufy data is deferred: the page renders from the local DB, then Inertia fetches
            // both props in one partial request (same group → one Pictufy call, cached 24h)
            'interiors' => Inertia::defer(fn () => $this->pictufyData($artwork, $mockups)['interiors'], 'pictufy'),
            'similarArtworks' => Inertia::defer(
                fn () => $this->localSimilarArtworks($this->pictufyData($artwork, $mockups)['similar_ids']),
                'pictufy'
            ),
        ]);
    }

    /**
     * Interiors + all similar artwork IDs (similar_mode=all) from the Pictufy /artwork endpoint.
     * Memoized per request and cached per artwork for 24h (failed/empty API responses are not cached).
     *
     * Pictufy returns every interior render it has (~175); only the ones whitelisted for the
     * artwork's geometry in config/mockups.php (pictufy_interiors) are kept, in that order.
     *
     * @return array{interiors: array<int, array{url: string, short_name: ?string}>, similar_ids: string[]}
     */
    private function pictufyData(Artwork $artwork, MockupService $mockups): array
    {
        if ($this->pictufyData !== null) {
            return $this->pictufyData;
        }

        // v3: similar_mode switched from 'in-inventory' to 'all'
        $cacheKey = "pictufy_artwork_v3_{$artwork->pictufy_id}";
        $data = Cache::get($cacheKey);

        if ($data === null) {
            // 'all' = every similar artwork, not only those in our Pictufy inventory;
            // localSimilarArtworks() then keeps only the ones we have locally.
            $response = $this->pictufy->getArtworkDetails($artwork->pictufy_id, ['similar_mode' => 'all']);
            $item = $response['items'][0] ?? null;
            $apiInteriors = $item['urls']['interiors'] ?? [];
            $geometry = $mockups->geometryFor($artwork);

            $data = [
                'interiors' => collect(config("mockups.pictufy_interiors.{$geometry}", []))
                    ->map(fn ($id) => $apiInteriors[$id] ?? null)
                    ->filter(fn ($interior) => ! empty($interior['url']))
                    ->map(fn ($interior) => [
                        'url' => $interior['url'],
                        'short_name' => $interior['short-name'] ?? null,
                    ])
                    ->values()
                    ->all(),
                'similar_ids' => collect($item['similar_artworks'] ?? [])
                    ->pluck('id')
                    ->filter()
                    ->map(fn ($id) => (string) $id)
                    ->reject(fn ($id) => $id === (string) $artwork->pictufy_id)
                    ->unique()
                    ->values()
                    ->all(),
            ];

            if ($item) {
                Cache::put($cacheKey, $data, now()->addDay());
            }
        }

        return $this->pictufyData = $data;
    }

    /**
     * Map Pictufy similar IDs to local, published artworks, keeping the API's similarity order.
     * Runs on every view, so artworks pruned since caching never show up.
     */
    private function localSimilarArtworks(array $similarIds)
    {
        if (empty($similarIds)) {
            return [];
        }

        $local = Artwork::whereIn('pictufy_id', $similarIds)
            ->where('grade', '>=', 1)
            ->get(['id', 'pictufy_id', 'title', 'img_thumb', 'img_medium'])
            ->keyBy(fn ($a) => (string) $a->pictufy_id);

        return collect($similarIds)->map(fn ($id) => $local->get($id))->filter()->values();
    }

    /**
     * Related Content (Equivalent to PictufyController@getRelatedContent)
     */
    public function getRelatedContent($id)
    {
        $artwork = Artwork::where('pictufy_id', $id)->first();

        // Εάν δεν βρεθεί το έργο, επιστρέφουμε άδεια arrays για να μην "σπάσει" το Vue
        if (!$artwork) {
            return response()->json([
                'moreFromArtist' => [],
                'youMayAlsoLike' => []
            ]);
        }

        // 1. More from this Artist: Ίδιος καλλιτέχνης, τυχαία σειρά, όριο 4 έργα
        $moreFromArtist = Artwork::where('artist_id', $artwork->artist_id)
            ->where('id', '!=', $artwork->id) // Εξαιρούμε το έργο που ήδη βλέπει ο χρήστης
            ->inRandomOrder()
            ->take(4)
            ->get();

        // 2. You May Also Like: Ίδια κατηγορία, τυχαία σειρά, όριο 21 έργα (για το Carousel).
        // A category can hold 30k+ artworks, so ORDER BY RAND() would sort all of them on every
        // artwork view: pick the ids at random from the category_id index instead (no row reads).
        $ids = Artwork::where('category_id', $artwork->category_id)
            ->where('id', '!=', $artwork->id)
            ->toBase() // plain ids: Eloquent's pluck would build a model per id (the key is cast)
            ->pluck('id');

        $youMayAlsoLike = $ids->isEmpty()
            ? collect()
            : Artwork::whereIn('id', $ids->random(min(21, $ids->count())))->get()->shuffle()->values();

        return response()->json([
            'moreFromArtist' => $moreFromArtist,
            'youMayAlsoLike' => $youMayAlsoLike
        ]);
    }
}
