<?php

namespace App\Models;

use App\Enums\SettingCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Key-value, so a new setting needs no migration. Each key replaces a value
 * that was hardcoded in the storefront's config.
 */
#[Fillable(['key', 'value', 'cast', 'group'])]
class Setting extends Model
{
    public const CREATED_AT = null;

    protected $primaryKey = 'key';

    protected $keyType = 'string';

    public $incrementing = false;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'cast' => SettingCast::class,
        ];
    }

    #[Scope]
    protected function group(Builder $query, string $group): void
    {
        $query->where('group', $group);
    }

    #[Scope]
    protected function adminEditable(Builder $query): void
    {
        $query->where('key', '!=', 'payment_instructions');
    }

    /**
     * What to call this key on screen.
     *
     * Written out rather than generated from the key, because a key is a
     * storage name and reads like one: "Shipping flat minor", "Tax rate bp",
     * "Note fit". The unit belongs in the help text beside the field, where
     * this screen already puts it, and the panel writes every other label by
     * hand.
     *
     * A key with no entry falls back to the generated form: the table takes a
     * new key without a migration, and a setting nobody has named yet should
     * still be editable.
     *
     * @var array<string, string>
     */
    private const LABELS = [
        'brand_name' => 'Brand name',
        'currency' => 'Currency code',
        'currency_symbol' => 'Currency symbol',
        'shipping_flat_minor' => 'Shipping, flat rate',
        'tax_rate_bp' => 'Tax rate',
        'default_sizes' => 'Default sizes',
        'low_stock_threshold' => 'Low stock threshold',
        'featured_limit' => 'Featured on the homepage',
        'payment_instructions' => 'How to pay',
        'tracking_url_template' => 'Tracking link',

        'note_shipping' => 'Shipping',
        'note_returns' => 'Returns',
        'note_fabric' => 'Fabric',
        'note_fit' => 'Fit',
        'note_care' => 'Care',
        'note_size_guide' => 'Size guide',
        'note_delivery' => 'Delivery',
        'note_delivery_methods' => 'Delivery methods',
        'note_embroidery' => 'Embroidery',

        'contact_email' => 'Email address',
        'contact_instagram' => 'Instagram',
        'contact_other_social' => 'Other social',
        'contact_hours' => 'Opening hours',
        'contact_response_time' => 'Response time',
    ];

    public function label(): string
    {
        return self::LABELS[$this->key] ?? Str::of($this->key)->replace('_', ' ')->ucfirst()->toString();
    }

    /**
     * The stored value, cast to the type the row declares.
     */
    public function castValue(): string|int|bool|array|null
    {
        return $this->cast->cast($this->value);
    }

    public static function value(string $key, mixed $default = null): mixed
    {
        $setting = static::query()->find($key);

        return $setting?->castValue() ?? $default;
    }

    public static function put(string $key, mixed $value, ?SettingCast $cast = null, string $group = 'commerce'): self
    {
        $setting = static::query()->firstOrNew(['key' => $key]);
        $cast ??= $setting->cast ?? SettingCast::String;

        $setting->forceFill([
            'cast' => $cast,
            'group' => $setting->exists ? $setting->group : $group,
            'value' => $cast->serialize($value),
        ])->save();

        return $setting;
    }

    /**
     * Every key in a group, keyed by name and cast.
     *
     * @return array<string, mixed>
     */
    public static function valuesInGroup(string $group): array
    {
        return static::query()->where('group', $group)->get()
            ->mapWithKeys(fn (self $setting) => [$setting->key => $setting->castValue()])
            ->all();
    }
}
