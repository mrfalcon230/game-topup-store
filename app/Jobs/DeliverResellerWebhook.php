<?php

namespace App\Jobs;

use App\Models\WebhookDelivery;
use App\Support\WebhookUrlGuard;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Throwable;

/**
 * Delivers one catalog event to one reseller endpoint, signed so they can prove
 * it came from us. Failures retry with backoff and are recorded either way.
 */
class DeliverResellerWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var array<int, int> */
    public array $backoff = [5, 15, 60, 180, 900];

    public function __construct(public WebhookDelivery $delivery) {}

    public function handle(): void
    {
        $webhook = $this->delivery->webhook;

        if ($webhook === null || ! $webhook->active) {
            return;
        }

        // Checked again here, not only when the URL was registered: a name can
        // be repointed at an internal address after the fact.
        if ($problem = WebhookUrlGuard::problemBeforeSend($webhook->url)) {
            $this->recordFailure($problem);

            $this->fail(new RuntimeException($problem));

            return;
        }

        $body = json_encode($this->delivery->payload, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $signature = hash_hmac('sha256', $body, $webhook->secret);

        $this->delivery->increment('attempts');

        try {
            $response = Http::timeout(10)
                // A redirect could land anywhere, including inside the network,
                // so it is a failure rather than something to follow.
                ->withoutRedirecting()
                ->withHeaders([
                    'X-Signature' => $signature,
                    'X-Event' => $this->delivery->event,
                    'Content-Type' => 'application/json',
                ])
                ->withBody($body, 'application/json')
                ->post($webhook->url);
        } catch (Throwable $e) {
            $this->recordFailure($e->getMessage());

            throw $e;
        }

        $this->delivery->forceFill(['status_code' => $response->status()])->save();
        $webhook->forceFill(['last_status' => $response->status(), 'last_called_at' => now()])->save();

        if ($response->redirect()) {
            $this->recordFailure('HTTP '.$response->status().' (redirect refused)');

            $this->fail(new RuntimeException('The endpoint answered with a redirect, which is not followed.'));

            return;
        }

        if ($response->failed()) {
            $this->recordFailure('HTTP '.$response->status());

            $response->throw();
        }

        $this->delivery->forceFill(['delivered_at' => now(), 'last_error' => null])->save();
    }

    public function failed(Throwable $exception): void
    {
        $this->recordFailure($exception->getMessage());
    }

    private function recordFailure(string $message): void
    {
        $this->delivery->forceFill(['last_error' => mb_substr($message, 0, 250)])->save();
    }
}
