<?php

namespace App\Models;

use App\Support\LogsActivity;
use Illuminate\Database\Eloquent\Model;

/**
 * Merchant credentials for one payment gateway, entered from the admin panel.
 * The credentials column is encrypted with the application key, so a database
 * dump alone does not expose live API keys.
 */
class PaymentGatewaySetting extends Model
{
    use LogsActivity;

    public const STATUS_UNTESTED = 'untested';

    public const STATUS_OK = 'ok';

    public const STATUS_FAILED = 'failed';

    protected $fillable = [
        'key',
        'enabled',
        'credentials',
        'status',
        'last_tested_at',
        'last_error',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'credentials' => 'encrypted:array',
            'last_tested_at' => 'datetime',
        ];
    }

    public function isReady(): bool
    {
        return $this->enabled && $this->status === self::STATUS_OK;
    }

    /**
     * Credentials with every value masked, for rendering in the panel.
     *
     * @return array<string, string>
     */
    public function maskedCredentials(): array
    {
        $masked = [];

        foreach (($this->credentials ?? []) as $name => $value) {
            $masked[$name] = is_string($value) && $value !== ''
                ? mb_substr($value, 0, 4).str_repeat('•', 8)
                : '';
        }

        return $masked;
    }
}
