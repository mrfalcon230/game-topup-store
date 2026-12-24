<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/**
 * One row per thing that changed in the catalog. Resellers read it as a delta
 * feed; the webhook dispatcher reads the same row.
 */
class CatalogChange extends Model
{
    public const TYPE_PRODUCT = 'product';

    public const TYPE_PRICE = 'price';

    public const TYPE_STOCK = 'stock';

    public const TYPE_IMAGE = 'image';

    public $timestamps = false;

    protected $fillable = ['type', 'action', 'subject_id', 'subject_label', 'payload', 'created_at'];

    protected function casts(): array
    {
        return ['payload' => 'array', 'created_at' => 'datetime'];
    }
}
