<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierProduct extends Model
{
    protected $fillable = ['supplier_id', 'product_id', 'external_id', 'last_payload', 'missing', 'last_synced_at'];

    protected function casts(): array
    {
        return ['last_payload' => 'array', 'missing' => 'boolean', 'last_synced_at' => 'datetime'];
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
