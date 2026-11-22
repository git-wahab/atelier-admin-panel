<?php

namespace App\Support;

use Illuminate\Support\Collection;

/**
 * The cart as the server reads it: a slug, a size and a quantity per line.
 *
 * Exactly the shape already sitting in the storefront's `localStorage`. The
 * client never learns or sends a variant id — it sends what it displays, and
 * the server resolves it — so a cart saved before a variant was rebuilt still
 * checks out, and a crafted id buys nothing.
 */
class CartLines
{
    /**
     * @param  Collection<int, array{slug: string, size: string, qty: int, key: string}>  $lines
     */
    private function __construct(public readonly Collection $lines) {}

    /**
     * Duplicate slug and size pairs are summed rather than kept apart, before
     * anything is validated.
     *
     * The cart already dedupes this way, so two lines of the same size are a
     * transport artefact rather than an intention. Summing first also closes
     * the obvious way round the per-line quantity cap: ten lines of ten is
     * one line of a hundred, and is rejected as one.
     *
     * @param  array<int, mixed>  $items
     */
    public static function fromRequest(array $items): self
    {
        $merged = [];

        foreach ($items as $item) {
            if (! is_array($item)) {
                continue;
            }

            $slug = is_string($item['slug'] ?? null) ? trim($item['slug']) : null;
            $size = is_string($item['size'] ?? null) ? trim($item['size']) : null;

            /*
             * A malformed line is passed through untouched rather than
             * dropped. Dropping it would hand the validator a shorter array
             * and report the error against the wrong index, or against
             * nothing at all.
             */
            if ($slug === null || $size === null || $slug === '' || $size === '') {
                $merged[] = $item;

                continue;
            }

            $key = $slug.'|'.$size;
            $qty = (int) ($item['qty'] ?? 0);

            if (isset($merged[$key])) {
                $merged[$key]['qty'] += $qty;

                continue;
            }

            $merged[$key] = ['slug' => $slug, 'size' => $size, 'qty' => $qty];
        }

        return new self(collect(array_values($merged))->map(function (array $line) {
            if (isset($line['slug'], $line['size'])) {
                $line['key'] = $line['slug'].'|'.$line['size'];
            }

            return $line;
        }));
    }

    /**
     * @return array<int, array{slug: string, size: string, qty: int, key: string}>
     */
    public function all(): array
    {
        return $this->lines->all();
    }

    /**
     * @return array<int, string>
     */
    public function slugs(): array
    {
        return $this->lines->pluck('slug')->unique()->values()->all();
    }

    public function isEmpty(): bool
    {
        return $this->lines->isEmpty();
    }
}
