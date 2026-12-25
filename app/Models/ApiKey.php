<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

/**
 * A reseller's key. The plain value exists only in the response that creates
 * it: everything stored is a SHA-256 hash, so a database dump cannot be replayed
 * against the API.
 */
class ApiKey extends Model
{
    /** @var array<int, string> */
    public const SCOPES = [
        'catalog:read',
        'stock:read',
        'prices:read',
        'orders:read',
        'orders:write',
        'webhooks:manage',
        'keys:manage',
    ];

    /** A reseller cannot pile up keys to multiply its rate limit. */
    public const MAX_ACTIVE_PER_USER = 5;

    protected $fillable = [
        'user_id',
        'name',
        'key_hash',
        'prefix',
        'scopes',
        'rate_limit_per_minute',
        'last_used_at',
        'last_used_ip',
        'revoked_at',
    ];

    protected $hidden = ['key_hash'];

    protected function casts(): array
    {
        return [
            'scopes' => 'array',
            'rate_limit_per_minute' => 'integer',
            'last_used_at' => 'datetime',
            'revoked_at' => 'datetime',
        ];
    }

    /**
     * @param  array<int, string>  $scopes
     * @return array{0: self, 1: string} the stored key and the plain value to show once
     */
    public static function issue(User $owner, string $name, array $scopes, int $rateLimit = 120): array
    {
        $plain = 'top_'.Str::random(48);

        $key = self::query()->create([
            'user_id' => $owner->id,
            'name' => $name,
            'key_hash' => hash('sha256', $plain),
            'prefix' => substr($plain, 0, 8),
            'scopes' => array_values(array_intersect($scopes, self::SCOPES)),
            'rate_limit_per_minute' => max(1, $rateLimit),
        ]);

        return [$key, $plain];
    }

    public static function findByPlain(string $plain): ?self
    {
        return self::query()
            ->where('key_hash', hash('sha256', $plain))
            ->whereNull('revoked_at')
            ->first();
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes ?? [], true);
    }

    public function isRevoked(): bool
    {
        return $this->revoked_at !== null;
    }

    public function touchUsage(?string $ip = null): void
    {
        $this->forceFill(['last_used_at' => now(), 'last_used_ip' => $ip])->saveQuietly();
    }

    /**
     * Retire this key and hand back a fresh one with the same rights.
     *
     * @return array{0: self, 1: string}
     */
    public function rotate(): array
    {
        $this->forceFill(['revoked_at' => now()])->save();

        return self::issue($this->user, $this->name, $this->scopes ?? [], $this->rate_limit_per_minute);
    }

    public static function activeCountFor(User $user): int
    {
        return self::query()
            ->where('user_id', $user->id)
            ->whereNull('revoked_at')
            ->count();
    }
}
