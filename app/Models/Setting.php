<?php

namespace App\Models;

use App\Enums\SettingCast;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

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
