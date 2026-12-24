<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An upstream feed the store pulls products, prices and stock from. Everything
 * about the shape of that feed lives in the mapping rows.
 */
class Supplier extends Model
{
    protected $fillable = [
        'name',
        'base_url',
        'api_key',
        'adapter',
        'active',
        'currency',
        'items_root',
        'markup_percent',
        'sync_interval_minutes',
        'last_sync_at',
        'last_status',
        'last_error',
    ];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'active' => 'boolean',
            'markup_percent' => 'decimal:2',
            'sync_interval_minutes' => 'integer',
            'last_sync_at' => 'datetime',
        ];
    }

    public function mappings(): HasMany
    {
        return $this->hasMany(SupplierMapping::class);
    }

    public function products(): HasMany
    {
        return $this->hasMany(SupplierProduct::class);
    }

    public function isDue(): bool
    {
        return $this->active
            && ($this->last_sync_at === null
                || $this->last_sync_at->copy()->addMinutes($this->sync_interval_minutes)->isPast());
    }
}
