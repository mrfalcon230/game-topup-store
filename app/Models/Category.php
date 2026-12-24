<?php

namespace App\Models;

use App\Support\LogsActivity;
use Database\Factories\CategoryFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class Category extends Model
{
    /** @use HasFactory<CategoryFactory> */
    use HasFactory;

    use LogsActivity;

    protected $fillable = [
        'meta_title',
        'meta_description',
        'name',
        'slug',
        'position',
        'parent_id',
        'sort_order',
        'visible',
        'icon',
        'image_path',
    ];

    protected $casts = [
        'visible' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (self $category): void {
            $category->slug ??= Str::slug($category->name);
        });
    }

    public function products(): HasMany
    {
        return $this->hasMany(Product::class);
    }

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('sort_order')->orderBy('name');
    }

    public function scopeVisible(Builder $query): Builder
    {
        return $query->where('visible', true);
    }

    public function scopeRoots(Builder $query): Builder
    {
        return $query->whereNull('parent_id');
    }

    /**
     * The navigation tree: visible roots in their order, each with its visible
     * children. One query, so a page can build its whole menu from this.
     *
     * @return Collection<int, self>
     */
    public static function navigation(): Collection
    {
        $all = self::query()
            ->visible()
            ->orderBy('sort_order')
            ->orderBy('name')
            ->get();

        $children = $all->whereNotNull('parent_id')->groupBy('parent_id');

        return $all->whereNull('parent_id')
            ->values()
            ->each(fn (self $root) => $root->setRelation('children', $children->get($root->id, collect())->values()));
    }
}
