<?php

namespace Database\Seeders;

use App\Enums\SettingCast;
use App\Models\Setting;
use Illuminate\Database\Seeder;

/**
 * Every key replaces a value that was hardcoded in the storefront's
 * lib/config.ts. The bracketed placeholders are seeded as they stand: the
 * brackets are a visible reminder that the copy is unwritten, and the
 * storefront already renders them.
 */
class SettingsSeeder extends Seeder
{
    public function run(): void
    {
        foreach ($this->settings() as [$key, $value, $cast, $group]) {
            Setting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $cast->serialize($value), 'cast' => $cast, 'group' => $group],
            );
        }
    }

    /**
     * @return array<int, array{0: string, 1: mixed, 2: SettingCast, 3: string}>
     */
    private function settings(): array
    {
        return [
            // Commerce. shipping_flat_minor and tax_rate_bp affect every new
            // order's total immediately on save, and neither alters an order
            // already placed.
            ['brand_name', '[Brand name]', SettingCast::String, 'commerce'],
            ['currency', 'USD', SettingCast::String, 'commerce'],
            ['currency_symbol', '$', SettingCast::String, 'commerce'],
            ['shipping_flat_minor', 0, SettingCast::Integer, 'commerce'],
            ['tax_rate_bp', 0, SettingCast::Integer, 'commerce'],
            ['default_sizes', ['XS', 'S', 'M', 'L', 'XL'], SettingCast::Json, 'commerce'],

            // What the dashboard calls low stock. Kept a setting rather than a
            // constant because the right number depends on how fast the shop
            // can restock, which only the shop knows.
            ['low_stock_threshold', 3, SettingCast::Integer, 'commerce'],

            // How many designs the homepage picks out. That layout is built for
            // a few large plates, so featuring past this asks which to drop
            // rather than quietly making the page twice as long.
            ['featured_limit', 3, SettingCast::Integer, 'commerce'],

            // The most important setting in the panel. An order confirmation
            // that does not say how to pay produces a customer who thinks they
            // have paid and a shop waiting for money.
            ['payment_instructions', 'We will email you payment details within one working day.', SettingCast::String, 'commerce'],

            // Where the shipped email's tracking button points. A list of
            // carrier URLs held in code is a thing that rots: the URLs change,
            // the shop switches courier, and the mail quietly links somewhere
            // wrong. Empty means the mail prints the carrier and number
            // without a link, which is still enough to look it up.
            ['tracking_url_template', '', SettingCast::String, 'commerce'],

            // Notes. note_embroidery and note_fabric feed the "what every
            // piece has in common" panel that replaces the two-column
            // comparison table.
            ['note_shipping', '[SHIPPING NOTE]', SettingCast::String, 'notes'],
            ['note_returns', '[RETURNS NOTE]', SettingCast::String, 'notes'],
            ['note_fabric', '[FABRIC DETAILS]', SettingCast::String, 'notes'],
            ['note_fit', '[FIT NOTES]', SettingCast::String, 'notes'],
            ['note_care', '[CARE INSTRUCTIONS]', SettingCast::String, 'notes'],
            ['note_size_guide', '[SIZE GUIDE AND FIT NOTES]', SettingCast::String, 'notes'],
            ['note_delivery', '[DELIVERY TIMES AND RETURNS POLICY]', SettingCast::String, 'notes'],
            ['note_delivery_methods', '[DELIVERY METHODS AND TIMES]', SettingCast::String, 'notes'],
            ['note_embroidery', 'Both sleeves, shoulder to cuff', SettingCast::String, 'notes'],

            // Contact.
            ['contact_email', '[EMAIL ADDRESS]', SettingCast::String, 'contact'],
            ['contact_instagram', '[INSTAGRAM HANDLE]', SettingCast::String, 'contact'],
            ['contact_other_social', '[OTHER SOCIAL]', SettingCast::String, 'contact'],
            ['contact_hours', '[SUPPORT HOURS]', SettingCast::String, 'contact'],
            ['contact_response_time', '[RESPONSE TIME]', SettingCast::String, 'contact'],
        ];
    }
}
