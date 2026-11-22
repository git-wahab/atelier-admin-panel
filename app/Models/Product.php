<?php

namespace App\Models;

use App\Enums\ImageRole;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;
use InvalidArgumentException;

#[Fillable([
    'slug', 'name', 'name_lead', 'name_tail', 'number', 'fleece', 'dot_hex',
    'threads', 'price_minor', 'short', 'description', 'motif', 'motif_note',
    'art_heading_lead', 'art_heading_tail', 'story', 'close_heading_lead',
    'close_heading_tail', 'position', 'is_active', 'is_featured', 'published_at',
])]
class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'position' => 'integer',
            'is_active' => 'boolean',
            'is_featured' => 'boolean',
            'published_at' => 'datetime',
        ];
    }

    /** @return HasMany<ProductVariant, $this> */
    public function variants(): HasMany
    {
        return $this->hasMany(ProductVariant::class)->orderBy('position');
    }

    /**
     * The variants a shopper may pick from. An inactive variant is a
     * discontinued size and leaves the picker entirely; a sold-out one stays
     * and is disabled.
     *
     * @return HasMany<ProductVariant, $this>
     */
    public function activeVariants(): HasMany
    {
        return $this->variants()->where('is_active', true);
    }

    /** @return HasMany<ProductImage, $this> */
    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class)->orderBy('position');
    }

    /** @return HasOne<ProductImage, $this> */
    public function hoodieImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->where('role', ImageRole::Hoodie);
    }

    /** @return HasOne<ProductImage, $this> */
    public function pairImage(): HasOne
    {
        return $this->hasOne(ProductImage::class)->where('role', ImageRole::Pair);
    }

    /** @return HasMany<ProductImage, $this> */
    public function galleryImages(): HasMany
    {
        return $this->images()->where('role', ImageRole::Gallery);
    }

    /** @return HasMany<ProductImage, $this> */
    public function figureImages(): HasMany
    {
        return $this->images()->where('role', ImageRole::Figure);
    }

    /** @return BelongsToMany<Collection, $this> */
    public function collections(): BelongsToMany
    {
        return $this->belongsToMany(Collection::class)
            ->withPivot('position')
            ->orderBy('collection_product.position');
    }

    /**
     * What to show beneath this product. Relations are one-way on purpose: an
     * editor often wants A to point at B without B pointing back.
     *
     * @return BelongsToMany<self, $this>
     */
    public function related(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'related_products', 'product_id', 'related_product_id')
            ->withPivot('position')
            ->orderBy('related_products.position');
    }

    /** @return BelongsToMany<self, $this> */
    public function relatedTo(): BelongsToMany
    {
        return $this->belongsToMany(self::class, 'related_products', 'related_product_id', 'product_id')
            ->withPivot('position');
    }

    /**
     * Visible on the public API: active, and published at a time that has passed.
     * A null published_at means never published.
     */
    #[Scope]
    protected function published(Builder $query): void
    {
        $query->where('is_active', true)
            ->whereNotNull('published_at')
            ->where('published_at', '<=', now());
    }

    #[Scope]
    protected function featured(Builder $query): void
    {
        $query->where('is_featured', true);
    }

    /**
     * Matches the admin index's search box and the API's `q` parameter.
     */
    #[Scope]
    protected function search(Builder $query, string $term): void
    {
        $like = '%'.$term.'%';

        $query->where(function (Builder $query) use ($like) {
            $query->where('name', 'like', $like)
                ->orWhere('number', 'like', $like)
                ->orWhere('motif', 'like', $like)
                ->orWhere('threads', 'like', $like)
                ->orWhere('slug', 'like', $like);
        });
    }

    /**
     * How many products the homepage will pick out. A setting rather than a
     * constant: the layout's capacity is a shop decision, not a schema one.
     */
    public static function featuredLimit(): int
    {
        return max(0, (int) Setting::value('featured_limit', 3));
    }

    /**
     * Whether featuring one more would pass the homepage's ceiling. Asked
     * before featuring, so the screen can offer the choice of what to drop
     * instead of silently growing the homepage.
     */
    public static function featuringWouldExceedLimit(): bool
    {
        return static::query()->featured()->count() >= static::featuredLimit();
    }

    /**
     * Whether the rendered heading reconstructs the full name. The admin form
     * shows this as a live preview; the form request rejects a mismatch.
     */
    public function headingMatchesName(): bool
    {
        $rebuilt = trim($this->name_lead.' '.($this->name_tail ?? ''));

        return $rebuilt === $this->name;
    }

    /**
     * True when any active variant has stock. Rolled up for the card payload
     * so a card can be marked sold out without carrying the variant array.
     */
    public function isInStock(): bool
    {
        return $this->activeVariants->contains(fn (ProductVariant $variant) => $variant->stock > 0);
    }

    public function totalStock(): int
    {
        return (int) $this->variants->sum('stock');
    }

    /**
     * Point this product at another. Guards the self-reference the pivot's
     * primary key cannot.
     */
    public function addRelated(self|int $related, int $position = 0): void
    {
        $relatedId = $related instanceof self ? $related->getKey() : $related;

        if ($relatedId === $this->getKey()) {
            throw new InvalidArgumentException('A product cannot be related to itself.');
        }

        $this->related()->syncWithoutDetaching([$relatedId => ['position' => $position]]);
    }
}
