<?php

namespace App\Traits;

use App\Models\Category;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Str;

trait BuildsArtworkQueries
{
    /**
     * InnoDB's default FULLTEXT stopwords: they are not indexed, so a required (+) stopword
     * would make the whole search match nothing.
     */
    private static array $searchStopwords = [
        'a', 'about', 'an', 'are', 'as', 'at', 'be', 'by', 'com', 'de', 'en', 'for', 'from', 'how',
        'i', 'in', 'is', 'it', 'la', 'of', 'on', 'or', 'that', 'the', 'this', 'to', 'was', 'what',
        'when', 'where', 'who', 'will', 'with', 'und', 'www',
    ];

    /**
     * Page size from ?per_page=, clamped so one request can't load the whole catalogue.
     */
    protected function perPage(Request $request, int $default = 30): int
    {
        return max(1, min(60, $request->integer('per_page', $default)));
    }

    /**
     * simplePaginate() in two steps for an Artwork query: the page's ids first, which MySQL reads
     * from a covering catalogue index (add_sort_keys_to_artworks_table) without touching the rows
     * it skips, then only those rows. With a sparse filter (one colour) deep in infinite scroll,
     * a single select * would read every skipped row. Relation queries (collection, list and
     * artist pages) are small and use simplePaginate() directly.
     */
    protected function paginateArtworks(Builder $query, int $perPage): Paginator
    {
        $page = Paginator::resolveCurrentPage();

        // One extra id tells whether there is a next page, as simplePaginate() does.
        $ids = (clone $query)->toBase()
            ->select('artworks.id')
            ->offset(($page - 1) * $perPage)
            ->limit($perPage + 1)
            ->pluck('id');

        $rows = $ids->isEmpty()
            ? collect()
            : $query->getModel()->newQuery()
                ->with($query->getEagerLoads())
                ->whereIn('artworks.id', $ids)
                ->get()
                ->keyBy('id');

        return new Paginator(
            $ids->map(fn ($id) => $rows->get($id))->filter()->values(),
            $perPage,
            $page,
            ['path' => Paginator::resolveCurrentPath()]
        );
    }

    /**
     * Shared logic to parse URL filters and Request params
     * Applies filters to the Artwork query builder.
     *
     * @param Builder|Relation $query
     * @param string|null $filters
     * @param Request $request
     * @return void
     */
    protected function buildFilteredQuery($query, $filters, Request $request)
    {
        $params = [
            'order' => $request->input('order', 'recommended'),
            'search' => $request->input('search'),
            'category_id' => null,
            'geometry' => [],
            'colors' => [],
        ];

        // --- A. Parse URL Filters ---
        if ($filters) {
            $segments = explode('/', $filters);
            foreach ($segments as $segment) {
                // Order
                if (in_array($segment, ['recommended', 'recently_added', 'best_selling', 'trending', 'oldest_first'])) {
                    $params['order'] = $segment;
                    continue;
                }

                // Category (Robust Parent/Child Parsing)
                if (Str::startsWith($segment, 'cat_')) {
                    $slugPart = substr($segment, 4); // Remove 'cat_'

                    // 1. Try finding by slug directly
                    $cat = Category::where('slug', $slugPart)->first();

                    // 2. If not found, try split (parent_child)
                    if (!$cat && str_contains($slugPart, '_')) {
                        [$parent, $child] = explode('_', $slugPart, 2);
                        $cat = Category::where('slug', $child)
                            ->where('parent_slug', $parent)
                            ->first();
                    }

                    if ($cat) $params['category_id'] = $cat->pictufy_id;
                    continue;
                }

                // Geometry
                if (in_array($segment, ['horizontal', 'vertical', 'square', 'panorama'])) {
                    $params['geometry'][] = $segment;
                    continue;
                }

                // Colors
                if (in_array($segment, ['red', 'orange', 'yellow', 'green', 'turquoise', 'blue', 'lilac', 'pink', 'highkey', 'lowkey'])) {
                    $params['colors'][] = $segment;
                    continue;
                }
            }
        }

        // --- B. Apply to Query ---

        // Search
        if (filled($params['search'])) {
            $this->applySearch($query, (string) $params['search']);
        }

        // Category
        if ($params['category_id']) {
            $query->where('category_id', $params['category_id']);
        }

        // Geometry
        if (!empty($params['geometry'])) {
            $query->whereIn('geometry', $params['geometry']);
        }

        // Colors
        if (!empty($params['colors'])) {
            $query->where(function ($q) use ($params) {
                foreach ($params['colors'] as $color) {
                    if ($color === 'highkey') $q->orWhere('is_highkey', true);
                    elseif ($color === 'lowkey') $q->orWhere('is_lowkey', true);
                    else $q->orWhere('has_' . $color, true);
                }
            });
        }

        // Sorting: every order is an indexed column (see the add_sort_keys_to_artworks_table
        // migration); an expression here would make MySQL sort the whole catalogue again.
        // The id tie-breaker keeps pages stable, so infinite scroll never repeats or skips.
        switch ($params['order']) {
            case 'recently_added':
                $query->orderByDesc('artworks.artwork_published_at')->orderByDesc('artworks.id');
                break;
            case 'oldest_first':
                $query->orderBy('artworks.artwork_published_at')->orderBy('artworks.id');
                break;
            case 'trending':
                $query->orderBy('artworks.trending_sort')->orderBy('artworks.id');
                break;
            case 'best_selling':
                $query->orderBy('artworks.best_seller_sort')->orderBy('artworks.id');
                break;
            case 'recommended':
            default:
                // Ranked artworks by rank, then the rest by grade (best first)
                $query->orderBy('artworks.recommended_sort')->orderBy('artworks.id');
                break;
        }
    }

    /**
     * FULLTEXT search on title, artist and keywords: every word must start a word in one of them
     * ("sea" finds sea, seascape, seaside). Words under 3 letters and stopwords are not indexed
     * by InnoDB, so they are left out; a whole number also matches the Pictufy id.
     */
    private function applySearch(Builder|Relation $query, string $term): void
    {
        $words = collect(preg_split('/[^\p{L}\p{N}]+/u', mb_strtolower($term), -1, PREG_SPLIT_NO_EMPTY))
            ->filter(fn (string $word) => mb_strlen($word) >= 3 && ! in_array($word, self::$searchStopwords, true))
            ->unique()
            ->take(8);

        $number = ctype_digit(trim($term)) ? (int) trim($term) : null;

        if ($words->isEmpty() && $number === null) {
            $query->whereRaw('0 = 1'); // nothing searchable: no results rather than a full scan

            return;
        }

        $query->where(function ($q) use ($words, $number) {
            if ($words->isNotEmpty()) {
                $q->whereFullText(
                    ['artworks.title', 'artworks.artist', 'artworks.keywords'],
                    $words->map(fn (string $word) => "+{$word}*")->implode(' '),
                    ['mode' => 'boolean']
                );
            }

            if ($number !== null) {
                $q->orWhere('artworks.pictufy_id', $number);
            }
        });
    }
}
