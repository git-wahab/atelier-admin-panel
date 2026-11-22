<?php

namespace App\Support;

use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;

/**
 * The settings the storefront is allowed to read.
 *
 * An allowlist, not a denylist. Serialising every row and removing the ones
 * that look internal means the next setting somebody adds is public by
 * default, and the first person to notice is whoever reads it in the network
 * tab.
 */
class PublicSettings
{
    /**
     * Keys in the public groups, renamed to the camelCase the storefront's
     * own config already used, so the migration is a changed import rather
     * than a rewrite of every reference.
     *
     * @var array<string, string>
     */
    private const COMMERCE = [
        'brand_name' => 'brandName',
        'currency' => 'currency',
        'currency_symbol' => 'currencySymbol',
        'shipping_flat_minor' => 'shippingFlat',
        'tax_rate_bp' => 'taxRateBp',
    ];

    /** @var array<string, string> */
    private const NOTES = [
        'note_shipping' => 'shipping',
        'note_returns' => 'returns',
        'note_fabric' => 'fabric',
        'note_fit' => 'fit',
        'note_care' => 'care',
        'note_size_guide' => 'sizeGuide',
        'note_delivery' => 'delivery',
        'note_delivery_methods' => 'deliveryMethods',
        'note_embroidery' => 'embroidery',
    ];

    /** @var array<string, string> */
    private const CONTACT = [
        'contact_email' => 'email',
        'contact_instagram' => 'instagram',
        'contact_other_social' => 'otherSocial',
        'contact_hours' => 'hours',
        'contact_response_time' => 'responseTime',
    ];

    /**
     * Deliberately absent: low_stock_threshold, featured_limit and
     * payment_instructions. The first two are how the panel runs the shop and
     * tell a visitor nothing; the third reaches the visitor through the order
     * response, where it belongs to an order rather than to the site.
     *
     * @return array<string, mixed>
     */
    public static function payload(): array
    {
        $stored = Setting::query()
            ->whereIn('group', ['commerce', 'notes', 'contact'])
            ->get()
            ->mapWithKeys(fn (Setting $setting) => [$setting->key => $setting->castValue()])
            ->all();

        $pick = fn (array $map) => collect($map)
            ->mapWithKeys(fn (string $as, string $key) => [$as => $stored[$key] ?? null])
            ->all();

        return [
            ...$pick(self::COMMERCE),
            'sizes' => self::sizesInPickerOrder($stored['default_sizes'] ?? []),
            'notes' => $pick(self::NOTES),
            'contact' => $pick(self::CONTACT),
        ];
    }

    /**
     * The union of sizes actually on sale, ordered by the admin's default set.
     *
     * The key keeps its name and shape so the storefront's existing `sizes`
     * export has somewhere to point during the migration. It should not be
     * read for availability: anything a shopper sees — the picker, the size
     * guide — reads the product's own sizes from `GET /products/{slug}`,
     * because across a larger catalogue this union describes no particular
     * product.
     *
     * @param  array<int, string>|mixed  $defaults
     * @return array<int, string>
     */
    private static function sizesInPickerOrder(mixed $defaults): array
    {
        $order = array_values(array_filter((array) $defaults, 'is_string'));

        $inUse = ProductVariant::query()
            ->active()
            ->whereHas('product', fn ($query) => $query->published())
            ->distinct()
            ->pluck('size')
            ->all();

        usort($inUse, function (string $a, string $b) use ($order) {
            $left = array_search($a, $order, strict: true);
            $right = array_search($b, $order, strict: true);

            /*
             * A size nobody listed as a default sorts to the end rather than
             * to the front, which is where `false < 0` would otherwise put it.
             */
            return [$left === false, $left === false ? $a : $left]
                <=> [$right === false, $right === false ? $b : $right];
        });

        return array_values($inUse);
    }
}
