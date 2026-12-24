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
            ->assertSee('الصفحة مش موجودة')
            ->assertSee('اتفرج على المنتجات');
    }

    #[Test]
    public function too_many_attempts_get_an_arabic_wait_page(): void
    {
        for ($attempt = 1; $attempt <= 5; $attempt++) {
            $this->post('/register', [
                'name' => 'محمود',
                'email' => "burst{$attempt}@example.com",
                'password' => 'secret-password',
                'password_confirmation' => 'secret-password',
            ]);
        }

        $this->post('/register', [
            'name' => 'محمود',
            'email' => 'burst-final@example.com',
            'password' => 'secret-password',
            'password_confirmation' => 'secret-password',
        ])
            ->assertStatus(429)
            ->assertSee('استنى شوية');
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
