<?php

namespace App\Services;

use App\Models\SocialProvider;
use Illuminate\Support\Facades\Http;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\User as SocialiteUser;
use RuntimeException;
use Throwable;

/**
 * Everything that talks to the social identity providers: pushing the stored
 * credentials into Socialite, running the connection test the panel button
 * calls, and deciding whether a provider handed back a verified email address.
 */
class SocialAuthService
{
    /**
     * Load the panel credentials into the config Socialite reads.
     */
    public function configure(SocialProvider $setting): void
    {
        $credentials = $setting->credentials ?? [];

        config([
            'services.'.$setting->provider => array_merge($credentials, [
                'redirect' => $setting->redirectUri(),
            ]),
        ]);
    }

    public function user(string $provider): SocialiteUser
    {
        return Socialite::driver($provider)->user();
    }

    /**
     * Did the provider confirm it owns the address? Google and Apple say so
     * explicitly. Facebook only returns addresses it has already confirmed, so
     * an address from there counts as confirmed.
     */
    public function emailVerified(string $provider, SocialiteUser $user): bool
    {
        $raw = $user->getRaw();

        return match ($provider) {
            'google' => filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOL),
            'apple' => filter_var($raw['email_verified'] ?? false, FILTER_VALIDATE_BOOL),
            'facebook' => filled($user->getEmail()),
            default => false,
        };
    }

    /**
     * Prove the stored credentials work, without a human in the loop.
     *
     * Each provider is asked a question only it can answer: a deliberately
     * bogus authorization code. Wrong credentials come back as `invalid_client`,
     * correct credentials as `invalid_grant` — the provider recognised us and
     * only rejected the fake code.
     *
     * @return array{ok: bool, message: string}
     */
    public function test(SocialProvider $setting): array
    {
        $credentials = $setting->credentials ?? [];

        foreach (array_keys(SocialProvider::FIELDS[$setting->provider] ?? []) as $field) {
            if (blank($credentials[$field] ?? null)) {
                return ['ok' => false, 'message' => 'ليست كل الحقول مكتملة — ناقص '.$field];
            }
        }

        try {
            return match ($setting->provider) {
                'google' => $this->testGoogle($setting, $credentials),
                'facebook' => $this->testFacebook($credentials),
                'apple' => $this->testApple($setting, $credentials),
                default => ['ok' => false, 'message' => 'مزوّد غير مدعوم'],
            };
        } catch (Throwable $e) {
            return ['ok' => false, 'message' => 'تعذّر الوصول إلى خدمة '.$setting->label().': '.$e->getMessage()];
        }
    }

    /**
     * @param  array<string, string>  $credentials
     * @return array{ok: bool, message: string}
     */
    private function testGoogle(SocialProvider $setting, array $credentials): array
    {
        $response = Http::asForm()->timeout(15)->post('https://oauth2.googleapis.com/token', [
            'code' => 'instinct-connection-test',
            'client_id' => $credentials['client_id'],
            'client_secret' => $credentials['client_secret'],
            'redirect_uri' => $setting->redirectUri(),
            'grant_type' => 'authorization_code',
        ]);

        return $this->verdict($response->json(), 'Google');
    }

    /**
     * @param  array<string, string>  $credentials
     * @return array{ok: bool, message: string}
     */
    private function testFacebook(array $credentials): array
    {
        $response = Http::timeout(15)->get('https://graph.facebook.com/v19.0/oauth/access_token', [
            'client_id' => $credentials['client_id'],
            'client_secret' => $credentials['client_secret'],
            'grant_type' => 'client_credentials',
        ]);

        if ($response->successful() && filled($response->json('access_token'))) {
            return ['ok' => true, 'message' => 'Facebook قبل المفاتيح ورجّع app token.'];
        }

        $message = $response->json('error.message') ?? 'رد غير متوقع من Facebook';

        return ['ok' => false, 'message' => 'Facebook رفض المفاتيح: '.$message];
    }

    /**
     * @param  array<string, string>  $credentials
     * @return array{ok: bool, message: string}
     */
    private function testApple(SocialProvider $setting, array $credentials): array
    {
        $secret = $this->appleClientSecret($credentials);

        $response = Http::asForm()->timeout(15)->post('https://appleid.apple.com/auth/token', [
            'grant_type' => 'authorization_code',
            'code' => 'instinct-connection-test',
            'client_id' => $credentials['client_id'],
            'client_secret' => $secret,
        ]);

        $verdict = $this->verdict($response->json(), 'Apple');

        if ($verdict['ok']) {
            $verdict['message'] = 'Apple قرأ الـ client secret الموقّع بالمفتاح وقبله.';
        }

        return $verdict;
    }

    /**
     * Turn an OAuth token endpoint reply into a verdict. `invalid_grant` means
     * the client credentials were accepted and only the fake code was refused.
     *
     * @param  array<string, mixed>  $body
     * @return array{ok: bool, message: string}
     */
    private function verdict(array $body, string $label): array
    {
        $error = $body['error'] ?? null;

        if ($error === 'invalid_grant') {
            return ['ok' => true, 'message' => $label.' قبل المفاتيح (رفض الكود التجريبي بس).'];
        }

        if ($error === null && isset($body['access_token'])) {
            return ['ok' => true, 'message' => $label.' أعاد توكن — المفاتيح صحيحة.'];
        }

        $detail = $body['error_description'] ?? $body['error'] ?? 'رد غير متوقع';

        return ['ok' => false, 'message' => $label.' رفض المفاتيح: '.$detail];
    }

    /**
     * Apple wants a short-lived JWT signed with the seller's .p8 key instead of
     * a plain client secret.
     *
     * @param  array<string, string>  $credentials
     */
    public function appleClientSecret(array $credentials): string
    {
        $key = openssl_pkey_get_private($credentials['private_key']);

        if ($key === false) {
            throw new RuntimeException('مفتاح .p8 غير صالح — تأكد من لصق الملف كاملًا بأسطره.');
        }

        $header = ['alg' => 'ES256', 'kid' => $credentials['key_id']];
        $payload = [
            'iss' => $credentials['team_id'],
            'iat' => time(),
            'exp' => time() + 300,
            'aud' => 'https://appleid.apple.com',
            'sub' => $credentials['client_id'],
        ];

        $input = $this->base64Url(json_encode($header)).'.'.$this->base64Url(json_encode($payload));

        if (! openssl_sign($input, $der, $key, OPENSSL_ALGO_SHA256)) {
            throw new RuntimeException('تعذّر التوقيع بـ .p8 على هذا الخادم.');
        }

        return $input.'.'.$this->base64Url($this->derToRaw($der));
    }

    private function base64Url(string $value): string
    {
        return rtrim(strtr(base64_encode($value), '+/', '-_'), '=');
    }

    /**
     * OpenSSL hands back a DER ECDSA signature; JWT wants the raw R||S pair.
     */
    private function derToRaw(string $der): string
    {
        $offset = 0;

        if (($der[$offset++] ?? '') !== "\x30") {
            throw new RuntimeException('توقيع ECDSA غير متوقع.');
        }

        $length = ord($der[$offset++]);

        if ($length & 0x80) {
            $offset += $length & 0x7F;
        }

        $raw = '';

        for ($i = 0; $i < 2; $i++) {
            if (($der[$offset++] ?? '') !== "\x02") {
                throw new RuntimeException('توقيع ECDSA غير متوقع.');
            }

            $length = ord($der[$offset++]);
            $integer = ltrim(substr($der, $offset, $length), "\x00");
            $offset += $length;
            $raw .= str_pad($integer, 32, "\x00", STR_PAD_LEFT);
        }

        return $raw;
    }
}
