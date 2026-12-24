<?php

namespace Tests\Feature;

use App\Models\SocialIdentity;
use App\Models\SocialProvider;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Contracts\Provider as SocialiteProvider;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SocialLoginTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function googleSetting(array $attributes = []): SocialProvider
    {
        return SocialProvider::query()->create(array_merge([
            'provider' => 'google',
            'enabled' => true,
            'credentials' => ['client_id' => 'client-123', 'client_secret' => 'secret-123'],
            'status' => SocialProvider::STATUS_UNTESTED,
        ], $attributes));
    }

    private function remoteUser(array $raw = [], string $id = 'google-1', ?string $email = 'new@example.com', string $name = 'محمود'): SocialiteUser
    {
        return (new SocialiteUser)->setRaw($raw)->map([
            'id' => $id,
            'nickname' => null,
            'name' => $name,
            'email' => $email,
            'avatar' => null,
        ]);
    }

    private function fakeSocialite(SocialiteUser $user): void
    {
        $driver = Mockery::mock(SocialiteProvider::class);
        $driver->shouldReceive('user')->andReturn($user);

        Socialite::shouldReceive('driver')->andReturn($driver);
    }

    #[Test]
    public function the_button_is_hidden_until_the_connection_test_passes(): void
    {
        $this->googleSetting(['status' => SocialProvider::STATUS_UNTESTED]);

        $this->get('/login')->assertOk()->assertDontSee('الدخول بـGoogle');

        SocialProvider::query()->where('provider', 'google')->update(['status' => SocialProvider::STATUS_OK]);

        $this->get('/login')->assertOk()->assertSee('الدخول بـGoogle');
    }

    #[Test]
    public function credentials_are_encrypted_at_rest(): void
    {
        $this->actingAs($this->admin())->put('/admin/social/google', [
            'credentials' => ['client_id' => 'client-123', 'client_secret' => 'super-secret-value'],
            'enabled' => '1',
        ])->assertRedirect();

        $raw = DB::table('social_providers')->where('provider', 'google')->value('credentials');
        $this->assertStringNotContainsString('super-secret-value', (string) $raw);

        $setting = SocialProvider::query()->where('provider', 'google')->sole();
        $this->assertSame('super-secret-value', $setting->credentials['client_secret']);
    }

    #[Test]
    public function a_wrong_key_fails_the_test_and_keeps_the_button_hidden(): void
    {
        $setting = $this->googleSetting(['status' => SocialProvider::STATUS_OK]);

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response([
                'error' => 'invalid_client',
                'error_description' => 'Unauthorized',
            ], 401),
        ]);

        $this->actingAs($this->admin())
            ->post('/admin/social/google/test')
            ->assertRedirect()
            ->assertSessionHas('error');

        $setting->refresh();
        $this->assertSame(SocialProvider::STATUS_FAILED, $setting->status);
        $this->assertStringContainsString('رفض المفاتيح', (string) $setting->last_error);

        $this->app['auth']->logout();
        $this->get('/login')->assertOk()->assertDontSee('الدخول بـGoogle');
    }

    #[Test]
    public function the_right_keys_pass_the_test_and_reveal_the_button(): void
    {
        $setting = $this->googleSetting();

        Http::fake([
            'oauth2.googleapis.com/*' => Http::response(['error' => 'invalid_grant'], 400),
        ]);

        $this->actingAs($this->admin())
            ->post('/admin/social/google/test')
            ->assertRedirect()
            ->assertSessionHas('status');

        $this->assertSame(SocialProvider::STATUS_OK, $setting->refresh()->status);
        $this->app['auth']->logout();
        $this->get('/login')->assertOk()->assertSee('الدخول بـGoogle');
    }

    #[Test]
    public function the_redirect_uri_is_shown_for_copying(): void
    {
        $this->actingAs($this->admin())->get('/admin/social')
            ->assertOk()
            ->assertSee(route('social.callback', 'google'), false)
            ->assertSee(route('social.callback', 'facebook'), false)
            ->assertSee(route('social.callback', 'apple'), false);
    }

    #[Test]
    public function an_untested_provider_is_not_routable(): void
    {
        $this->googleSetting(['status' => SocialProvider::STATUS_FAILED]);

        $this->get('/auth/google/redirect')->assertNotFound();
        $this->get('/auth/google/callback?code=abc')->assertNotFound();
    }

    #[Test]
    public function a_new_customer_is_created_from_a_verified_provider_account(): void
    {
        $this->googleSetting(['status' => SocialProvider::STATUS_OK]);
        $this->fakeSocialite($this->remoteUser(['email_verified' => true]));

        $this->get('/auth/google/callback?code=abc')->assertRedirect(route('account.show'));

        $this->assertAuthenticated();
        $user = User::query()->where('email', 'new@example.com')->sole();
        $this->assertSame($user->id, auth()->id());
        $this->assertNotNull($user->email_verified_at);
        $this->assertDatabaseHas('social_identities', [
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-1',
        ]);
    }

    #[Test]
    public function an_existing_account_is_linked_instead_of_duplicated(): void
    {
        $this->googleSetting(['status' => SocialProvider::STATUS_OK]);
        $existing = User::factory()->create(['email' => 'customer@topup.test']);
        $this->fakeSocialite($this->remoteUser(['email_verified' => true], 'google-2', 'customer@topup.test'));

        $this->get('/auth/google/callback?code=abc')->assertRedirect(route('account.show'));

        $this->assertAuthenticatedAs($existing->fresh());
        $this->assertSame(1, User::query()->where('email', 'customer@topup.test')->count());
        $this->assertSame(1, SocialIdentity::query()->where('user_id', $existing->id)->count());
    }

    #[Test]
    public function an_unverified_provider_email_is_rejected(): void
    {
        $this->googleSetting(['status' => SocialProvider::STATUS_OK]);
        $existing = User::factory()->create(['email' => 'customer@topup.test']);
        $this->fakeSocialite($this->remoteUser(['email_verified' => false], 'google-3', 'customer@topup.test'));

        $this->get('/auth/google/callback?code=abc')
            ->assertRedirect(route('login'))
            ->assertSessionHasErrors('social');

        $this->assertGuest();
        $this->assertSame(0, SocialIdentity::query()->count());
        $this->assertSame(1, User::query()->count());
    }

    #[Test]
    public function a_known_identity_logs_the_customer_straight_in(): void
    {
        $this->googleSetting(['status' => SocialProvider::STATUS_OK]);
        $user = User::factory()->create();
        SocialIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => 'google',
            'provider_user_id' => 'google-9',
            'email' => $user->email,
            'email_verified_at' => now(),
        ]);

        $this->fakeSocialite($this->remoteUser(['email_verified' => true], 'google-9', $user->email));

        $this->get('/auth/google/callback?code=abc')->assertRedirect(route('account.show'));
        $this->assertAuthenticatedAs($user);
    }
}
