<?php

namespace Tests\Feature;

use App\Models\User;
use App\Support\Totp;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function the_algorithm_matches_the_rfc_test_vector(): void
    {
        // RFC 6238, SHA-1, secret "12345678901234567890".
        $secret = Totp::base32Encode('12345678901234567890');

        $this->assertSame('287082', Totp::code($secret, 59));
        $this->assertSame('081804', Totp::code($secret, 1111111109));
    }

    #[Test]
    public function a_code_is_accepted_within_the_drift_window_only(): void
    {
        $secret = Totp::generateSecret();
        $now = time();

        $this->assertTrue(Totp::verify($secret, Totp::code($secret, $now)));
        $this->assertTrue(Totp::verify($secret, Totp::code($secret, $now - 30)));
        $this->assertFalse(Totp::verify($secret, Totp::code($secret, $now - 120)));
        $this->assertFalse(Totp::verify($secret, '000000') && Totp::code($secret, $now) !== '000000');
    }

    private function adminWithTwoFactor(): array
    {
        $secret = Totp::generateSecret();

        $admin = User::factory()->admin()->create([
            'password' => Hash::make('password'),
        ]);
        $admin->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => ['AAAA1111', 'BBBB2222'],
        ])->save();

        return [$admin->refresh(), $secret];
    }

    #[Test]
    public function the_secret_is_encrypted_at_rest(): void
    {
        [$admin, $secret] = $this->adminWithTwoFactor();

        $raw = DB::table('users')->where('id', $admin->id)->value('two_factor_secret');

        $this->assertStringNotContainsString($secret, (string) $raw);
        $this->assertSame($secret, $admin->two_factor_secret);
    }

    #[Test]
    public function a_password_alone_does_not_sign_an_admin_in(): void
    {
        [$admin] = $this->adminWithTwoFactor();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.challenge'));

        $this->assertGuest();
    }

    #[Test]
    public function the_right_code_completes_the_sign_in(): void
    {
        [$admin, $secret] = $this->adminWithTwoFactor();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password']);
        $this->post('/two-factor/challenge', ['code' => Totp::code($secret)])
            ->assertRedirect(route('admin.dashboard'));

        $this->assertAuthenticatedAs($admin);
    }

    #[Test]
    public function a_wrong_code_is_refused(): void
    {
        [$admin] = $this->adminWithTwoFactor();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password']);

        $this->post('/two-factor/challenge', ['code' => '123456'])
            ->assertSessionHasErrors('code');

        $this->assertGuest();
    }

    #[Test]
    public function a_recovery_code_works_once(): void
    {
        [$admin] = $this->adminWithTwoFactor();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password']);
        $this->post('/two-factor/challenge', ['code' => 'AAAA1111'])->assertRedirect();
        $this->assertAuthenticatedAs($admin);

        auth()->logout();

        $this->post('/login', ['email' => $admin->email, 'password' => 'password']);
        $this->post('/two-factor/challenge', ['code' => 'AAAA1111'])->assertSessionHasErrors('code');
        $this->assertGuest();
    }

    #[Test]
    public function enrolment_requires_the_password_and_confirmation(): void
    {
        $admin = User::factory()->admin()->create(['password' => Hash::make('password')]);

        $this->actingAs($admin)
            ->postJson('/account/security/enable', ['password' => 'wrong'])
            ->assertStatus(422);

        $response = $this->actingAs($admin)
            ->postJson('/account/security/enable', ['password' => 'password'])
            ->assertOk();

        $secret = $response->json('secret');
        $this->assertNotEmpty($secret);
        $this->assertStringContainsString('otpauth://totp/', (string) $response->json('otpauth_uri'));
        $this->assertFalse($admin->refresh()->hasTwoFactorEnabled());

        $this->actingAs($admin)
            ->postJson('/account/security/confirm', ['code' => Totp::code($secret)])
            ->assertOk()
            ->assertJsonStructure(['recovery_codes']);

        $this->assertTrue($admin->refresh()->hasTwoFactorEnabled());
    }

    #[Test]
    public function disabling_clears_the_factor(): void
    {
        [$admin] = $this->adminWithTwoFactor();

        $this->actingAs($admin)
            ->postJson('/account/security/disable', ['password' => 'password'])
            ->assertOk();

        $admin->refresh();
        $this->assertFalse($admin->hasTwoFactorEnabled());
        $this->assertNull($admin->two_factor_secret);
    }
}
