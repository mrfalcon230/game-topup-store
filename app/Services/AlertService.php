<?php

namespace App\Services;

use App\Mail\AdminAlertMail;
use App\Models\AdminAlert;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Throwable;

/**
 * Raises an alert the seller will actually see: a row the panel lists, and an
 * email to every admin account. Mail failures are swallowed — an alert must
 * never break the order that triggered it.
 */
class AlertService
{
    /**
     * @param  array<string, mixed>  $meta
     */
    public function raise(string $type, string $title, ?string $body = null, array $meta = []): AdminAlert
    {
        $alert = AdminAlert::query()->create([
            'type' => $type,
            'title' => $title,
            'body' => $body,
            'meta' => $meta,
        ]);

        foreach (User::query()->where('role', 'admin')->get() as $admin) {
            try {
                Mail::to($admin->email)->queue(new AdminAlertMail($alert));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $alert;
    }
}
