<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Testing\TestResponse;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        // Blade templates call @vite(); tests do not build assets.
        $this->withoutVite();
    }

    /**
     * Posts a payment webhook the way the gateway would: the signature is
     * computed over the exact bytes that are sent, not over a re-encoded array.
     *
     * @param  array<string, mixed>  $payload
     */
    protected function sendWebhook(array $payload, ?string $signature = null, string $provider = 'fakegateway'): TestResponse
    {
        $body = json_encode($payload, JSON_THROW_ON_ERROR);
        $signature ??= hash_hmac('sha256', $body, (string) config("payments.providers.{$provider}.secret"));

        return $this->call(
            'POST',
            "/api/v1/webhooks/payments/{$provider}",
            server: [
                'HTTP_ACCEPT' => 'application/json',
                'CONTENT_TYPE' => 'application/json',
                'HTTP_X-SIGNATURE' => $signature,
            ],
            content: $body,
        );
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    protected function sendWebhookWithRawSignature(array $payload, string $rawSignature): TestResponse
    {
        return $this->sendWebhook($payload, $rawSignature);
    }
}
