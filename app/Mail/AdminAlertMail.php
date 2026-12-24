<?php

namespace App\Mail;

use App\Models\AdminAlert;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class AdminAlertMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public function __construct(public AdminAlert $alert) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: 'تنبيه: '.$this->alert->title);
    }

    public function build(): self
    {
        $title = e($this->alert->title);
        $body = nl2br(e((string) $this->alert->body));
        $type = e($this->alert->type);

        return $this->html(<<<HTML
            <div dir="rtl" style="font-family:Tahoma,Arial,sans-serif;color:#141a22">
                <h2>{$title}</h2>
                <p>{$body}</p>
                <p style="color:#5b6472;font-size:12px">النوع: {$type}</p>
            </div>
            HTML);
    }
}
