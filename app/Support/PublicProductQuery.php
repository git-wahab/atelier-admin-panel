<?php

namespace App\Support;

use App\Models\Collection;
use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * The catalogue listing, read out of the query string.
 *
 * Shared by `GET /products` and `GET /collections/{slug}`, which are the same
 * query with a different starting point — so the two cannot drift into
 * paginating differently or disagreeing about what "published" means.
 */
class PublicProductQuery
{
    public const DEFAULT_PER_PAGE = 24;

    public const MAX_PER_PAGE = 60;

    /**
     * Sorts a caller may ask for, mapped to the column and direction each one
     * means. An allowlist because a sort arriving from a query string is
     * untrusted input, and handing it to `orderBy` unchecked turns a listing
     * into a way to probe the schema.
     *
     * @var array<string, array{0: string, 1: string}>
     */
    private const SORTS = [
        'position' => ['position', 'asc'],
        'newest' => ['published_at', 'desc'],
        'price_asc' => ['price_minor', 'asc'],
        'price_desc' => ['price_minor', 'desc'],
    ];

    public function __construct(private readonly Request $request) {}

    /**
     * Everything a card needs, eager-loaded.
     *
     * `activeVariants` is loaded because `inStock` is rolled up from it: left
     * lazy, a page of twenty-four cards would fire twenty-four more queries,
     * and it would do it behind a cache that hides the cost until the cache
     * is cold.
     *
     * @return LengthAwarePaginator<int, Product>
     */
    public function results(?Collection $within = null): LengthAwarePaginator
    {
        $query = $within === null
            ? Product::query()->published()
            : $within->publishedProducts()->getQuery();

        $query->with(['hoodieImage', 'activeVariants']);

        $this->applyFilters($query);
        $this->applySort($query, ordersByPivot: $within !== null);

        return $query->paginate($this->perPage(), page: $this->page())->withQueryString();
    }

    /**
     * @param  Builder<Product>  $query
     */
    private function applyFilters(Builder $query): void
    {
        if (($term = trim((string) $this->request->query('q', ''))) !== '') {
            $query->search($term);
        }

        if ($this->request->query('featured') === '1') {
            $query->featured();
        }

        /*
         * Only meaningful on `GET /products`; a collection endpoint has
         * already narrowed to one, and narrowing twice would silently return
         * nothing when the two disagree.
         */
        $slug = trim((string) $this->request->query('collection', ''));

        if ($slug !== '') {
            $query->whereHas('collections', fn (Builder $collections) => $collections
                ->where('collections.slug', $slug));
        }
    }

    /**
     * @param  Builder<Product>  $query
     */
    private function applySort(Builder $query, bool $ordersByPivot): void
    {
        $asked = (string) $this->request->query('sort', 'position');

        /*
         * Inside a collection, `position` means the editor's running order for
         * that collection, which is the pivot's — the relation already applies
         * it, so the default is to leave it alone. An explicit sort still
         * wins, because somebody who asked for cheapest first means it.
         */
        if ($ordersByPivot && ! array_key_exists($asked, self::SORTS)) {
            return;
        }

        if ($ordersByPivot && $asked === 'position') {
            return;
        }

        [$column, $direction] = self::SORTS[$asked] ?? self::SORTS['position'];

        $query->reorder()->orderBy($column, $direction);

        /*
         * A stable tiebreak. Without it, two products sharing a price can swap
         * places between page one and page two and the same card appears
         * twice while another never appears at all.
         */
        $query->orderBy('id');
    }

    public function page(): int
    {
        return max(1, (int) $this->request->query('page', 1));
    }

    /**
     * Capped, because the cap is what stops one request asking for the whole
     * catalogue and every image URL in it.
     */
    public function perPage(): int
    {
        $asked = (int) $this->request->query('per_page', self::DEFAULT_PER_PAGE);

        if ($asked < 1) {
            return self::DEFAULT_PER_PAGE;
        }

        return min($asked, self::MAX_PER_PAGE);
    }

    /**
     * The paginator's own payload is Laravel's shape, not this API's. Written
     * out so the storefront reads `perPage` and `lastPage` rather than
     * `per_page`, `last_page` and eleven keys it has no use for.
     *
     * @param  LengthAwarePaginator<int, Product>  $results
     * @return array<string, mixed>
     */
    public static function meta(LengthAwarePaginator $results): array
    {
        return [
            'meta' => [
                'page' => $results->currentPage(),
                'perPage' => $results->perPage(),
                'total' => $results->total(),
                'lastPage' => $results->lastPage(),
            ],
            'links' => [
                'next' => $results->nextPageUrl(),
            ],
        ];
    }
}
