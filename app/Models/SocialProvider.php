<?php

namespace App\Models;

use App\Support\LogsActivity;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * One social sign-in provider configured by the store owner. The credentials
 * column is encrypted with the application key, and the provider's button stays
 * hidden on the storefront until a connection test has passed — the same rule
 * the payment gateways follow.
 */
class SocialProvider extends Model
{
    use LogsActivity;

    public const STATUS_UNTESTED = 'untested';

    public const STATUS_OK = 'ok';

    public const STATUS_FAILED = 'failed';

    /**
     * Provider key => the label shown to customers.
     *
     * @var array<string, string>
     */
    public const PROVIDERS = [
        'google' => 'Google',
        'facebook' => 'Facebook',
        'apple' => 'Apple',
    ];

    /**
     * Which credential fields each provider needs.
     *
     * @var array<string, array<string, string>>
     */
    public const FIELDS = [
        'google' => ['client_id' => 'Client ID', 'client_secret' => 'Client Secret'],
        'facebook' => ['client_id' => 'App ID', 'client_secret' => 'App Secret'],
        'apple' => [
            'client_id' => 'Service ID',
            'team_id' => 'Team ID',
            'key_id' => 'Key ID',
            'private_key' => 'Private key (.p8)',
        ],
    ];

    protected $fillable = [
        'provider',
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

    public function label(): string
    {
        return self::PROVIDERS[$this->provider] ?? $this->provider;
    }

    public function isReady(): bool
    {
        if (! $this->enabled || $this->status !== self::STATUS_OK) {
            return false;
        }

        foreach (array_keys(self::FIELDS[$this->provider] ?? []) as $field) {
            if (blank($this->credentials[$field] ?? null)) {
                return false;
            }
        }

        return true;
    }

    public function redirectUri(): string
    {
        return route('social.callback', $this->provider);
    }

    /**
     * The providers whose buttons may be drawn right now.
     *
     * @return Collection<int, self>
     */
    public static function ready(): Collection
    {
        return static::query()->get()->filter(fn (self $row) => $row->isReady())->values();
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
