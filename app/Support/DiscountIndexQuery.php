<?php

namespace App\Support;

use App\Enums\DiscountState;
use App\Models\DiscountCode;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Reads the discounts index's filters out of the query string and builds the
 * query from them, the way `OrderIndexQuery` does for orders.
 *
 * Unlike the orders and messages screens this one opens on everything: a code
 * list is short, and the state worth acting on is not the same for everybody
 * — somebody writing a campaign wants the expired ones.
 */
class DiscountIndexQuery
{
    public const ANY_STATE = 'all';

    public function __construct(private readonly Request $request) {}

    /**
     * @return array<string, string>
     */
    public function filters(): array
    {
        return array_filter([
            'q' => trim((string) $this->request->query('q', '')),
            'state' => $this->state(),
        ], fn (string $value) => $value !== '');
    }

    public function state(): string
    {
        $state = (string) $this->request->query('state', self::ANY_STATE);

        return DiscountState::tryFrom($state) !== null ? $state : self::ANY_STATE;
    }

    /**
     * @return LengthAwarePaginator<int, DiscountCode>
     */
    public function results(int $perPage): LengthAwarePaginator
    {
        $filters = $this->filters();
        $state = DiscountState::tryFrom($filters['state'] ?? self::ANY_STATE);

        return DiscountCode::query()
            ->when(
                isset($filters['q']),
                fn (Builder $query) => $query->search($filters['q']),
            )
            ->when(
                $state !== null,
                fn (Builder $query) => $query->inState($state),
            )
            ->orderBy('code')
            ->paginate($perPage)
            ->withQueryString();
    }
}
