<?php

namespace App\Support;

use App\Models\ActivityLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * Records who changed what, with the before and after of every attribute that
 * actually moved. Values that look like secrets are masked before they are
 * written, so the log never becomes a second copy of the API keys.
 *
 * The actor comes from AuditContext — captured once, at the start of the request
 * — not from auth()->id() at write time. A queue worker writing a wallet row has
 * no current request, and asking the auth manager there returns whoever the last
 * web request was; the log would then name an innocent customer.
 */
trait LogsActivity
{
    public static function bootLogsActivity(): void
    {
        static::created(fn (Model $model) => self::writeActivity($model, ActivityLog::ACTION_CREATED, [
            'after' => self::maskSecrets($model->getAttributes()),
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

            self::writeActivity($model, ActivityLog::ACTION_UPDATED, [
                'before' => self::maskSecrets($before),
                'after' => self::maskSecrets($after),
            ]);
        });

        static::deleted(fn (Model $model) => self::writeActivity($model, ActivityLog::ACTION_DELETED, [
            'before' => self::maskSecrets($model->getOriginal()),
        ]));
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private static function writeActivity(Model $model, string $action, array $changes): void
    {
        $context = app(AuditContext::class);

        ActivityLog::query()->create([
            'user_id' => $context->actorId(),
            'action' => $action,
            'subject_type' => $model::class,
            'subject_id' => $model->getKey(),
            'subject_label' => self::activityLabel($model),
            'changes' => $changes,
            'ip' => $context->ip,
            'user_agent' => $context->userAgent,
        ]);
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
