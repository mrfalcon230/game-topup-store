<?php

namespace App\Models;

use App\Enums\Currency;
use App\Support\LogsActivity;
use App\Support\PriceList;
use Database\Factories\ProductFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Storage;

class Product extends Model
{
    /** @use HasFactory<ProductFactory> */
    use HasFactory, SoftDeletes;

    use LogsActivity;

    protected $fillable = [
        'category_id',
        'sku',
        'name',
        'platform',
        'region',
        'description',
        'meta_title',
        'meta_description',
        'og_image_path',
        'image_path',
        'price_minor',
        'compare_at_price_minor',
        'supplier_stock',
        'manual_override',
        'currency',
        'is_active',
        'fulfillment_type',
        'player_id_min',
        'player_id_max',
        'player_id_label',
    ];

    /**
     * Public URL for the product image, or null when the seller has not added
     * one — the storefront then falls back to its generated artwork.
     *
     * @var array<int, string>
     */
    protected $appends = ['image_url'];

    protected function imageUrl(): Attribute
    {
        return Attribute::get(fn (): ?string => filled($this->image_path)
            ? url(Storage::disk('public')->url($this->image_path))
            : null);
    }

    protected static function booted(): void
    {
        // Replacing an image, or removing the product for good, takes the old
        // file with it so the disk does not fill with orphans.
        static::updated(function (self $product): void {
            if (! $product->wasChanged('image_path')) {
                return;
            }

            $previous = $product->getOriginal('image_path');

            if (is_string($previous) && $previous !== '' && $previous !== $product->image_path) {
                Storage::disk('public')->delete($previous);
            }
        });

        static::forceDeleted(function (self $product): void {
            if (filled($product->image_path)) {
                Storage::disk('public')->delete($product->image_path);
            }

            foreach ($product->images()->pluck('path') as $path) {
                Storage::disk('public')->delete($path);
            }
        });
    }

    /** Topped up by the buyer's player ID, not by a code or an account. */
    public function isPlayerId(): bool
    {
        return $this->fulfillment_type === 'player_id';
    }

    /**
     * Can it be bought right now?
     *
     * A code product needs stock in hand. A player-ID product has no stock to
     * hold: the seller tops the account up by hand after the order, so an
     * empty code count is not "sold out".
     */
    public function inStock(): bool
    {
        return $this->isPlayerId() || (int) $this->available_codes_count > 0;
    }

    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'compare_at_price_minor' => 'integer',
            'supplier_stock' => 'integer',
            'manual_override' => 'boolean',
            'currency' => Currency::class,
            'is_active' => 'boolean',
            'player_id_min' => 'integer',
            'player_id_max' => 'integer',
        ];
    }

    public function reviews(): HasMany
    {
        return $this->hasMany(Review::class);
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    public function images(): HasMany
    {
        return $this->hasMany(ProductImage::class);
    }

    /**
     * The three sizes of the product picture, each with its own dimensions and
     * byte size so a client can build a correct srcset.
     *
     * @return array<string, array{url: string, width: int, height: int, size_bytes: int}>|null
     */
    public function imageSizes(): ?array
    {
        $images = $this->relationLoaded('images')
            ? $this->images
            : $this->images()->get();

        if ($images->isEmpty()) {
            return null;
        }

        return $images->mapWithKeys(fn (ProductImage $image): array => [
            $image->variant => [
                'url' => url(Storage::disk('public')->url($image->path)),
                'width' => $image->width,
                'height' => $image->height,
                'size_bytes' => $image->size_bytes,
            ],
        ])->all();
    }

    /**
     * The discount percentage, derived — never stored. Null when there is no
     * compare-at price, or when it is not actually higher than the price.
     */
    public function discountPercent(): ?int
    {
        return PriceList::discountPercent($this->compare_at_price_minor, $this->price_minor);
    }

    public function codes(): HasMany
    {
        return $this->hasMany(ProductCode::class);
    }

    public function availableCodes(): HasMany
    {
        return $this->codes()->where('status', 'available');
    }

    /** @param Builder<Product> $query */
    public function scopeActive(Builder $query): void
    {
        $query->where('is_active', true);
    }

    /** @param Builder<Product> $query */
    public function scopeSearch(Builder $query, ?string $term): void
    {
        if ($term === null || $term === '') {
            return;
        }

        $query->where(function (Builder $query) use ($term): void {
            $query->where('name', 'like', "%{$term}%")
                ->orWhere('sku', 'like', "%{$term}%")
                ->orWhere('platform', 'like', "%{$term}%");
        });
    }
}
