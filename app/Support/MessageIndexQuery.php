<?php

namespace App\Support;

use App\Enums\ContactMessageStatus;
use App\Models\ContactMessage;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Reads the messages index's filters out of the query string and builds the
 * query from them, the way `OrderIndexQuery` does for orders: one reading
 * decides both the rows and what the filter bar shows as applied, so the two
 * cannot disagree.
 */
class MessageIndexQuery
{
    /**
     * An inbox opens on what has not been dealt with. `all` is how somebody
     * asks for the rest; an empty query string is not, because that is what
     * arriving on the screen looks like.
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
        ], fn (string $value) => $value !== '');
    }

    /** Whether anything beyond the screen's own default is applied. */
    public function isDefaultView(): bool
    {
        return $this->filters() === ['status' => ContactMessageStatus::New->value];
    }

    public function status(): string
    {
        $status = (string) $this->request->query('status', ContactMessageStatus::New->value);

        return $status === self::ANY_STATUS || ContactMessageStatus::tryFrom($status) !== null
            ? $status
            : ContactMessageStatus::New->value;
    }

    /**
     * @return LengthAwarePaginator<int, ContactMessage>
     */
    public function results(int $perPage): LengthAwarePaginator
    {
        $filters = $this->filters();

        return ContactMessage::query()
            ->with('handler')
            ->when(
                isset($filters['q']),
                fn (Builder $query) => $query->search($filters['q']),
            )
            ->when(
                ($filters['status'] ?? self::ANY_STATUS) !== self::ANY_STATUS,
                fn (Builder $query) => $query->where('status', $filters['status']),
            )
            ->latest('created_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }
}
