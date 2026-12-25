<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** A short note after a password change: if it was not you, say so now. */
class PasswordChangedNotification extends Notification
{
    use Queueable;

    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('باسورد حسابك اتغيّر')
            ->greeting('أهلاً '.$notifiable->name)
            ->line('باسورد حسابك اتغيّر دلوقتي، وكل الأجهزة التانية خرجت من الحساب.')
            ->line('لو ده مش إنت، رد على الإيميل ده فورًا عشان نوقف الحساب.')
            ->salutation('متجر الشحن');
    }
}
