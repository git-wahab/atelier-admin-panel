<?php

namespace App\Support;

use App\Models\Product;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Reads the products index's filters out of the query string and builds the
 * query from them.
 *
 * Kept beside the controller rather than inside it because the same reading
 * decides three separate things — the rows, which filters show as applied, and
 * whether dragging a row is allowed at all — and those three must not be able
 * to disagree.
 */
class ProductIndexQuery
{
    /**
     * Sorts a caller may ask for. Anything else falls back to `position`:
     * a column name arriving from the query string is untrusted input, and
     * passing it to orderBy unchecked is how an index becomes a way to probe
     * the schema.
     *
     * @var array<int, string>
     */
    public const SORTS = ['position', 'number', 'name', 'price_minor', 'created_at'];

    public function __construct(private readonly Request $request) {}

    public function sort(): string
    {
        $sort = (string) $this->request->query('sort', 'position');

        return in_array($sort, self::SORTS, strict: true) ? $sort : 'position';
    }

    public function direction(): string
    {
        return $this->request->query('direction') === 'desc' ? 'desc' : 'asc';
    }

    /**
     * Every filter that is actually applied, for redisplay in the filter bar.
     *
     * @return array<string, string>
     */
    public function filters(): array
    {
        return array_filter([
            'q' => trim((string) $this->request->query('q', '')),
            'status' => (string) $this->request->query('status', ''),
            'featured' => (string) $this->request->query('featured', ''),
            'collection' => (string) $this->request->query('collection', ''),
            'stock' => (string) $this->request->query('stock', ''),
        ], fn (string $value) => $value !== '');
    }

    /**
     * Dragging reorders rows by writing `position`, so it only means anything
     * while the list is actually in position order and nothing is filtered out
     * of the middle of it.
     */
    public function isReorderable(): bool
    {
        return $this->filters() === []
            && $this->sort() === 'position'
            && $this->direction() === 'asc';
    }

    /**
     * @return LengthAwarePaginator<int, Product>
     */
    public function results(int $perPage): LengthAwarePaginator
    {
        $filters = $this->filters();

        return Product::query()
            ->with('hoodieImage')
            ->withSum('variants as total_stock', 'stock')
            ->when(
                isset($filters['q']),
                fn (Builder $query) => $query->search($filters['q']),
            )
            ->when(
                isset($filters['status']),
                fn (Builder $query) => $query->where('is_active', $filters['status'] === 'active'),
            )
            ->when(
                isset($filters['featured']),
                fn (Builder $query) => $query->where('is_featured', $filters['featured'] === 'yes'),
            )
            ->when(
                isset($filters['collection']),
                fn (Builder $query) => $query->whereHas(
                    'collections',
                    fn (Builder $collection) => $collection->whereKey($filters['collection']),
                ),
            )
            ->when(
                isset($filters['stock']),
                fn (Builder $query) => $filters['stock'] === 'in'
                    ? $query->whereHas('variants', fn (Builder $v) => $v->where('stock', '>', 0))
                    : $query->whereDoesntHave('variants', fn (Builder $v) => $v->where('stock', '>', 0)),
            )
            ->orderBy($this->sort(), $this->direction())
            ->orderBy('id')
            ->paginate($perPage)
            ->withQueryString();
    }
}
