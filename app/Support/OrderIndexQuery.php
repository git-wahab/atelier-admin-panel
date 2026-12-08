<?php

namespace App\Support;

use App\Enums\OrderStatus;
use App\Models\Order;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

/**
 * Reads the orders index's filters out of the query string and builds the
 * query from them, the way `ProductIndexQuery` does for the catalogue: one
 * reading decides both the rows and what the filter bar shows as applied, so
 * the two cannot disagree.
 */
class OrderIndexQuery
{
    /**
     * The screen opens on the queue that needs work rather than on everything
     * ever sold. `all` is how somebody asks for the rest; an empty query
     * string is not, because that is what arriving on the screen looks like.
     */
    public const ANY_STATUS = 'all';

    public function __construct(private readonly Request $request) {}

    /**
     * Every filter actually applied, for redisplay in the filter bar. The
     * default status is in here too: it is applied, so it shows as applied.
     *
     * @return array<string, string>
     */
    public function filters(): array
    {
        return array_filter([
            'q' => trim((string) $this->request->query('q', '')),
            'status' => $this->status(),
            'from' => $this->date('from'),
            'to' => $this->date('to'),
        ], fn (string $value) => $value !== '');
    }

    /** Whether anything beyond the screen's own default is applied. */
    public function isDefaultView(): bool
    {
        return $this->filters() === ['status' => OrderStatus::AwaitingConfirmation->value];
    }

    public function status(): string
    {
        $status = (string) $this->request->query('status', OrderStatus::AwaitingConfirmation->value);

        return $status === self::ANY_STATUS || OrderStatus::tryFrom($status) !== null
            ? $status
            : OrderStatus::AwaitingConfirmation->value;
    }

    /**
     * A date a person typed, or nothing. An unparseable one is dropped rather
     * than guessed at: a filter nobody asked for is worse than none.
     */
    private function date(string $key): string
    {
        $value = trim((string) $this->request->query($key, ''));

        if ($value === '') {
            return '';
        }

        try {
            return Carbon::createFromFormat('Y-m-d', $value)->toDateString();
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * @return LengthAwarePaginator<int, Order>
     */
    public function results(int $perPage): LengthAwarePaginator
    {
        $filters = $this->filters();

        return Order::query()
            ->withSum('items as item_count', 'qty')
            ->when(
                isset($filters['q']),
                fn (Builder $query) => $query->search($filters['q']),
            )
            ->when(
                ($filters['status'] ?? self::ANY_STATUS) !== self::ANY_STATUS,
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->when(
                isset($filters['from']),
                fn (Builder $query) => $query->whereDate('created_at', '>=', $filters['from']),
            )
            ->when(
                isset($filters['to']),
                fn (Builder $query) => $query->whereDate('created_at', '<=', $filters['to']),
            )
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }
}
