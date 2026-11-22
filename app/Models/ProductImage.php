<?php

namespace App\Models;

use App\Enums\ImageRatio;
use App\Enums\ImageRole;
use Database\Factories\ProductImageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

#[Fillable([
    'product_id', 'role', 'path', 'alt', 'caption', 'note', 'ratio',
    'focal_position', 'is_plain', 'width', 'height', 'position',
])]
class ProductImage extends Model
{
    /** @use HasFactory<ProductImageFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'role' => ImageRole::class,
            'ratio' => ImageRatio::class,
            'is_plain' => 'boolean',
            'width' => 'integer',
            'height' => 'integer',
            'position' => 'integer',
        ];
    }

    /** @return BelongsTo<Product, $this> */
    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    #[Scope]
    protected function role(Builder $query, ImageRole $role): void
    {
        $query->where('role', $role);
    }

    /**
     * The absolute URL the API serves. Paths are stored relative so the CDN
     * host can change without rewriting every row.
     */
    public function url(): string
    {
        return Storage::disk(config('filesystems.default'))->url($this->path);
    }
}
