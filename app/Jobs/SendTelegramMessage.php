<?php

namespace App\Jobs;

use App\Services\TelegramService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Telegram is off the request path: a slow or blocked API must never hold up a
 * checkout, a webhook or an admin screen.
 */
class SendTelegramMessage implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var array<int, int> */
    public array $backoff = [5, 30];

    public function __construct(
        public string $type,
        public string $title,
        public string $body = '',
    ) {}

    public function handle(TelegramService $telegram): void
    {
        $telegram->send($this->type, $this->title, $this->body);
    }
}
