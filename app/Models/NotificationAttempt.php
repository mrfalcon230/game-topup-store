<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** The last twenty sends, so a silent bot can be diagnosed from the panel. */
class NotificationAttempt extends Model
{
    public $timestamps = false;

    protected $fillable = ['type', 'title', 'ok', 'error', 'created_at'];

    protected function casts(): array
    {
        return ['ok' => 'boolean', 'created_at' => 'datetime'];
    }
}
