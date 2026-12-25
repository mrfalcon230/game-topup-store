<?php

namespace App\Addons;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * One installed addon.
 *
 * The row is the switch: enabled or not, how many times it has failed, and the
 * manifest it was installed with. Nothing about an addon lives in .env, so the
 * panel can turn it on and off without a deploy.
 *
 * @property int $id
 * @property string $slug
 * @property string $name
 * @property string $version
 * @property string|null $author
 * @property string|null $description
 * @property array<string, mixed>|null $manifest
 * @property bool $enabled
 * @property int $failures
 * @property string|null $last_error
 */
class Addon extends Model
{
    protected $table = 'addons';

    protected $fillable = [
        'slug',
        'name',
        'version',
        'author',
        'description',
        'manifest',
        'enabled',
        'failures',
        'last_error',
        'enabled_at',
        'disabled_at',
        'installed_at',
    ];

    protected function casts(): array
    {
        return [
            'manifest' => 'array',
            'enabled' => 'boolean',
            'failures' => 'integer',
            'enabled_at' => 'datetime',
            'disabled_at' => 'datetime',
            'installed_at' => 'datetime',
        ];
    }

    /**
     * @param  Builder<self>  $query
     * @return Builder<self>
     */
    public function scopeEnabled(Builder $query): Builder
    {
        return $query->where('enabled', true);
    }

    /**
     * The description in the reader's language, falling back to English and
     * then to whatever language the addon did ship.
     */
    public function descriptionIn(?string $locale = null): ?string
    {
        $map = $this->manifest['description'] ?? null;

        if (! is_array($map) || $map === []) {
            return $this->description;
        }

        $locale = strtolower($locale ?? (string) app()->getLocale());
        $short = substr($locale, 0, 2);

        return $map[$locale] ?? $map[$short] ?? $map['en'] ?? (array_values($map)[0] ?? $this->description);
    }

    public function folder(): string
    {
        return rtrim((string) config('addons.path', base_path('addons')), '/').'/'.$this->slug;
    }

    public function providerClass(): string
    {
        return 'Addons\\'.Str::studly($this->slug).'\\Provider';
    }

    /**
     * Count one failure and switch the addon off once it has used up its
     * chances.
     *
     * @return bool true when this failure disabled the addon
     */
    public function recordFailure(string $message): bool
    {
        $limit = max(1, (int) config('addons.failures_before_disable', 3));

        $this->failures = $this->failures + 1;
        $this->last_error = Str::limit($message, 480, '');

        $disabled = false;

        if ($this->failures >= $limit) {
            $this->enabled = false;
            $this->disabled_at = now();
            $disabled = true;
        }

        $this->save();

        return $disabled;
    }
}
