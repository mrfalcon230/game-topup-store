<?php

namespace App\Providers;

use App\Models\ActivityLog;
use App\Models\AdminAlert;
use App\Models\Product;
use App\Models\User;
use App\Services\AlertService;
use App\Support\AuditContext;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

/**
 * Who did what, and when — the events the model-level LogsActivity trait cannot
 * see, because nothing about them is a row being written.
 *
 * The trait already covers create/update/delete on products, orders, coupons,
 * settings, categories, currencies and gateway credentials. What it cannot cover:
 *
 *   - signing in, failing to sign in, signing out
 *   - a password being changed (the row changes, but "who changed it" is the
 *     point, and a masked `password => ***` diff does not say it was a reset)
 *   - a role being raised to admin
 *   - a price moving, which is the quietest way to steal from a shop
 *   - a run of failed sign-ins on one account, which is the only visible part
 *     of a password-guessing attack
 *
 * Everything here is written to the same activity_logs table the panel already
 * lists, so there is one place to look.
 */
class AuditServiceProvider extends ServiceProvider
{
    /** How many failed sign-ins on one account before the seller hears about it. */
    private const FAILED_LOGIN_BURST = 5;

    private const FAILED_LOGIN_WINDOW_MINUTES = 10;

    public function register(): void
    {
        // One context per request: filled by CaptureAuditContext, read by every
        // audit write. Scoped rather than singleton so a long-lived worker
        // (Octane, a queue daemon) cannot carry one request's actor into the
        // next one.
        $this->app->scoped(AuditContext::class);
    }

    public function boot(): void
    {
        Event::listen(Login::class, function (Login $event): void {
            // The actor is the person who just signed in: the context was
            // captured before the session existed, so it cannot know them yet.
            $this->record('login', $event->user, $event->user->email, null, $event->user->getKey());
        });

        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user !== null) {
                $this->record('logout', $event->user, $event->user->email, null, $event->user->getKey());
            }
        });

        Event::listen(Failed::class, function (Failed $event): void {
            $email = (string) ($event->credentials['email'] ?? '');
            $this->record('login_failed', null, $email !== '' ? $email : 'unknown');

            $this->alertOnFailedLoginBurst($email);
        });

        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            $this->record('password_reset', $event->user, $event->user->email, null, $event->user->getKey());
        });

        // A password or a role changing is an `updated` row like any other; it
        // gets its own action so the panel can filter for it without reading
        // diffs.
        User::updated(function (User $user): void {
            $changed = array_keys($user->getChanges());

            if (in_array('password', $changed, true)) {
                $this->record('password_changed', $user, $user->email);
            }

            foreach (['role', 'is_admin'] as $attribute) {
                if (in_array($attribute, $changed, true)) {
                    $this->record('role_changed', $user, $user->email, [
                        'before' => [$attribute => $user->getOriginal($attribute)],
                        'after' => [$attribute => $user->getAttribute($attribute)],
                    ]);
                }
            }
        });

        // The price is the number an attacker with panel access changes: a small
        // edit, a real loss, and nobody notices a diff. It raises an alert.
        Product::updated(function (Product $product): void {
            $changed = $product->getChanges();

            if (! array_key_exists('price_minor', $changed)) {
                return;
            }

            $this->record('price_changed', $product, $product->name, [
                'before' => ['price_minor' => $product->getOriginal('price_minor')],
                'after' => ['price_minor' => $product->getAttribute('price_minor')],
            ]);

            try {
                app(AlertService::class)->raise(
                    AdminAlert::TYPE_PRICE_CHANGED,
                    'سعر منتج اتغير: '.$product->name,
                    'السعر اتغير من '.$product->getOriginal('price_minor').' إلى '.$product->getAttribute('price_minor').' (بالقرش).',
                    ['product_id' => $product->getKey(), 'url' => '/admin/products/'.$product->getKey().'/edit'],
                );
            } catch (\Throwable $e) {
                report($e);
            }
        });
    }

    /**
     * @param  array<string, mixed>|null  $changes
     */
    private function record(string $action, ?object $subject, ?string $label, ?array $changes = null, ?int $actorId = null): void
    {
        try {
            $context = $this->app->make(AuditContext::class);

            ActivityLog::query()->create([
                'user_id' => $actorId ?? $context->actorId(),
                'action' => $action,
                'subject_type' => $subject !== null ? $subject::class : 'auth',
                'subject_id' => $subject?->getKey(),
                'subject_label' => $label !== null ? Str::limit($label, 120, '') : null,
                'changes' => $changes,
                'ip' => $context->ip,
                'user_agent' => $context->userAgent,
            ]);
        } catch (\Throwable $e) {
            // An audit write must never break the request it is auditing.
            report($e);
        }
    }

    private function alertOnFailedLoginBurst(string $email): void
    {
        if ($email === '') {
            return;
        }

        try {
            $attempts = ActivityLog::query()
                ->where('action', 'login_failed')
                ->where('subject_label', $email)
                ->where('created_at', '>=', now()->subMinutes(self::FAILED_LOGIN_WINDOW_MINUTES))
                ->count();

            // Exactly at the threshold: one alert per burst, not one per attempt.
            if ($attempts !== self::FAILED_LOGIN_BURST) {
                return;
            }

            app(AlertService::class)->raise(
                AdminAlert::TYPE_LOGIN_BURST,
                'محاولات دخول فاشلة متكررة على '.$email,
                $attempts.' محاولات فاشلة في '.self::FAILED_LOGIN_WINDOW_MINUTES.' دقايق من '.$this->app->make(AuditContext::class)->ip.'. الحساب اتقفل مؤقتًا بالـrate limit.',
                ['email' => $email, 'ip' => $this->app->make(AuditContext::class)->ip],
            );
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
