<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * A shopper who hits a wall should read why in Arabic, on a page that still
 * looks like the store — not a white screen or a stack trace.
 */
class ErrorPagesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function a_missing_page_explains_itself_in_arabic(): void
    {
        $this->get('/this-page-does-not-exist')
            ->assertNotFound()
            ->assertSee('الصفحة مش موجودة');
    }

    #[Test]
    public function too_many_attempts_answer_in_arabic(): void
    {
        // Order tracking is open to anyone, so it is the page that answers a
        // flood — with the limiter's own Arabic sentence or the wait page.
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/track', [
                'reference' => 'ORD-NOTHERE',
                'contact' => "burst{$attempt}@example.com",
            ]);
        }

        $this->post('/track', [
            'reference' => 'ORD-NOTHERE',
            'contact' => 'burst-final@example.com',
        ])
            ->assertStatus(429)
            ->assertSee('استنى');
    }

    #[Test]
    public function an_api_client_still_gets_json_not_a_web_page(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->postJson('/api/v1/auth/login', [
                'email' => 'nobody@example.com',
                'password' => 'wrong-password',
            ]);
        }

        $this->postJson('/api/v1/auth/login', [
            'email' => 'nobody@example.com',
            'password' => 'wrong-password',
        ])
            ->assertStatus(429)
            ->assertJsonStructure(['message']);
    }
}
