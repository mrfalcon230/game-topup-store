<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SupplierMapping extends Model
{
    public const FIELDS = ['external_id', 'name', 'price', 'stock', 'image', 'description'];

    public const TRANSFORMS = ['none', 'divide_100', 'multiply_100', 'int', 'string'];

    protected $fillable = ['supplier_id', 'field', 'source_path', 'transform', 'required'];

    protected function casts(): array
    {
        return ['required' => 'boolean'];
    }

    public function supplier(): BelongsTo
    {
        return $this->belongsTo(Supplier::class);
    }
}
