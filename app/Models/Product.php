<?php

namespace App\Models;

use App\Enums\Currency;
use App\Support\LogsActivity;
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
        'image_path',
        'price_minor',
        'currency',
        'is_active',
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
            ? Storage::disk('public')->url($this->image_path)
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
        });
    }

    protected function casts(): array
    {
        return [
            'price_minor' => 'integer',
            'currency' => Currency::class,
            'is_active' => 'boolean',
        ];
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(Category::class);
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
