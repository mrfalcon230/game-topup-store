<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Storage;

class ProductImage extends Model
{
    public const THUMB = 'thumb';

    public const MEDIUM = 'medium';

    public const FULL = 'full';

    protected $fillable = ['product_id', 'variant', 'path', 'width', 'height', 'size_bytes'];

    protected $appends = ['url'];

    protected function casts(): array
    {
        return [
            'width' => 'integer',
            'height' => 'integer',
            'size_bytes' => 'integer',
        ];
    }

    protected function url(): Attribute
    {
        return Attribute::get(
            fn (): string => url(Storage::disk('public')->url($this->path)),
        );
    }

    protected static function booted(): void
    {
        // The row and the file go together.
        static::deleted(function (self $image): void {
            Storage::disk('public')->delete($image->path);
        });
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
