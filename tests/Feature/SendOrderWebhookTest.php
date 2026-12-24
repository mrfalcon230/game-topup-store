<?php

namespace Tests\Feature;

use App\Jobs\SendOrderWebhook;
use App\Models\Order;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SendOrderWebhookTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_posts_a_signed_payload_to_the_configured_url(): void
    {
        config([
            'payments.outbound_webhook.url' => 'https://merchant.test/hooks/orders',
            'payments.outbound_webhook.secret' => 'hook-secret',
        ]);

        Http::fake();

        $order = Order::factory()->fulfilled()->create(['total_minor' => 15000]);

        (new SendOrderWebhook($order))->handle();

        Http::assertSent(function (Request $request) use ($order): bool {
            $expected = hash_hmac('sha256', $request->body(), 'hook-secret');

            return $request->url() === 'https://merchant.test/hooks/orders'
                && $request->hasHeader('X-Signature', $expected)
                && $request['order'] === $order->reference
                && $request['event'] === 'order.fulfilled';
        });
    }

    #[Test]
    public function it_does_nothing_when_no_url_is_configured(): void
    {
        config(['payments.outbound_webhook.url' => null]);
        Http::fake();

        (new SendOrderWebhook(Order::factory()->fulfilled()->create()))->handle();

        Http::assertNothingSent();
    }
}
