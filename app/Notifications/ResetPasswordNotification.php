<?php

namespace App\Notifications;

use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Notifications\Messages\MailMessage;

/**
 * The reset mail, in Arabic, in the shop's own voice.
 *
 * Laravel's default is English and opens with "Hello!" — in a shop that writes
 * in Egyptian Arabic, an English reset mail is the one message a customer
 * cannot tell from a phishing attempt.
 */
class ResetPasswordNotification extends ResetPassword
{
    public function toMail($notifiable): MailMessage
    {
        $url = url(route('password.reset', [
            'token' => $this->token,
            'email' => $notifiable->getEmailForPasswordReset(),
        ], false));

        $minutes = (int) config('auth.passwords.users.expire', 60);

        return (new MailMessage)
            ->subject('تغيير باسورد حسابك')
            ->greeting('أهلاً '.$notifiable->name)
            ->line('وصلنا طلب لتغيير باسورد حسابك. لو الطلب ده مش منك، متعملش حاجة والباسورد هيفضل زي ما هو.')
            ->action('اختار باسورد جديد', $url)
            ->line('اللينك شغال '.$minutes.' دقيقة وبيستخدم مرة واحدة.')
            ->salutation('متجر الشحن');
    }
}
