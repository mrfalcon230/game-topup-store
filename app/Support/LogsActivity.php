<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Records who changed what, with the before and after of every attribute that
 * actually moved. Values that look like secrets are masked before they are
 * written, so the log never becomes a second copy of the API keys.
 */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(fn (Model $model) => ActivityLog::query()->create([
            'user_id' => auth()->id(),
            'action' => ActivityLog::ACTION_CREATED,
            'subject_type' => $model::class,
            'subject_id' => $model->getKey(),
            'subject_label' => self::activityLabel($model),
            'changes' => ['after' => self::maskSecrets($model->getAttributes())],
            'ip' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 250, ''),
        ]));

        static::updated(function (Model $model): void {
            $before = [];
            $after = [];

            foreach ($model->getChanges() as $key => $value) {
                if (in_array($key, ['updated_at', 'created_at'], true)) {
                    continue;
                }

                $before[$key] = $model->getOriginal($key);
                $after[$key] = $value;
            }

            if ($before === []) {
                return;
            }

            ActivityLog::query()->create([
                'user_id' => auth()->id(),
                'action' => ActivityLog::ACTION_UPDATED,
                'subject_type' => $model::class,
                'subject_id' => $model->getKey(),
                'subject_label' => self::activityLabel($model),
                'changes' => [
                    'before' => self::maskSecrets($before),
                    'after' => self::maskSecrets($after),
                ],
                'ip' => request()->ip(),
                'user_agent' => Str::limit((string) request()->userAgent(), 250, ''),
            ]);
        });

        static::deleted(fn (Model $model) => ActivityLog::query()->create([
            'user_id' => auth()->id(),
            'action' => ActivityLog::ACTION_DELETED,
            'subject_type' => $model::class,
            'subject_id' => $model->getKey(),
            'subject_label' => self::activityLabel($model),
            'changes' => ['before' => self::maskSecrets($model->getOriginal())],
            'ip' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 250, ''),
        ]));
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    private static function maskSecrets(array $attributes): array
    {
        foreach ($attributes as $key => $value) {
            if (self::looksSecret((string) $key)) {
                $attributes[$key] = $value === null ? null : '***';
            }
        }

        return $attributes;
    }

    private static function looksSecret(string $key): bool
    {
        foreach (['secret', 'password', 'credentials', 'api_key', 'apikey', 'private_key', 'token', 'two_factor'] as $needle) {
            if (str_contains(strtolower($key), $needle)) {
                return true;
            }
        }

        return false;
    }

    private static function activityLabel(Model $model): ?string
    {
        foreach (['name', 'code', 'key', 'reference', 'email', 'provider'] as $attribute) {
            $value = $model->getAttribute($attribute);

            if (is_string($value) && $value !== '') {
                return Str::limit($value, 120, '');
            }
        }

        return null;
    }
}
