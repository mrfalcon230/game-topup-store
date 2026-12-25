<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\SocialIdentity;
use App\Models\SocialProvider;
use App\Models\User;
use App\Services\SocialAuthService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;
use Throwable;

/**
 * Sign in with Google / Facebook / Apple.
 *
 * A provider only answers at all once its panel card is enabled and its
 * connection test has passed, and an account is only linked to an existing
 * store account when the provider confirms the address.
 */
class SocialAuthController extends Controller
{
    public function redirect(Request $request, string $provider, SocialAuthService $social): RedirectResponse
    {
        $setting = $this->ready($provider);

        if ($request->user()) {
            // Started from inside a signed-in session: the owner is linking this
            // provider to the account they already hold.
            $request->session()->put('social.link_user_id', $request->user()->id);
        }

        $social->configure($setting);

        return Socialite::driver($provider)->redirect();
    }

    public function callback(Request $request, string $provider, SocialAuthService $social): RedirectResponse
    {
        $setting = $this->ready($provider);

        if ($request->filled('error')) {
            return redirect()->route('login')->withErrors(['social' => 'أُلغي الدخول من جانب '.$setting->label().'.']);
        }

        $social->configure($setting);

        try {
            $remote = $social->user($provider);
        } catch (Throwable $e) {
            report($e);

            return redirect()->route('login')->withErrors(['social' => 'الدخول بـ'.$setting->label().' لم يكتمل. أعد المحاولة أو ادخل بالبريد.']);
        }

        $identity = SocialIdentity::query()
            ->where('provider', $provider)
            ->where('provider_user_id', $remote->getId())
            ->first();

        if ($identity) {
            Auth::login($identity->user);
            $request->session()->regenerate();

            return redirect()->intended(route('account.show'));
        }

        $email = $remote->getEmail();
        $verified = $email !== null && $social->emailVerified($provider, $remote);

        // Linking from an existing session: the owner proved both sides, so the
        // provider's address only needs to be confirmed by the provider.
        $linkUserId = $request->session()->pull('social.link_user_id');

        if ($linkUserId && ($owner = User::query()->find($linkUserId))) {
            if (! $verified) {
                return redirect()->route('account.show')
                    ->withErrors(['social' => $setting->label().' لم يؤكد أنك مالك هذا البريد، فلن نربطه بالحساب.']);
            }

            SocialIdentity::query()->create([
                'user_id' => $owner->id,
                'provider' => $provider,
                'provider_user_id' => $remote->getId(),
                'email' => $email,
                'email_verified_at' => now(),
            ]);

            return redirect()->route('account.show')
                ->with('status', 'تم ربط حساب '.$setting->label().' بحسابك. يمكنك الدخول به من الآن.');
        }

        if (! $verified) {
            return redirect()->route('login')->withErrors([
                'social' => 'لم يؤكد المزوّد أنك مالك هذا البريد، فلن نستخدمه للدخول. ادخل بكلمة المرور.',
            ]);
        }

        $existing = User::query()->where('email', $email)->first();

        if ($existing) {
            // Same person, different door: link instead of creating a duplicate.
            SocialIdentity::query()->create([
                'user_id' => $existing->id,
                'provider' => $provider,
                'provider_user_id' => $remote->getId(),
                'email' => $email,
                'email_verified_at' => now(),
            ]);

            Auth::login($existing);
            $request->session()->regenerate();

            return redirect()->intended(route('account.show'))
                ->with('status', 'ربطنا الدخول بـ'.$setting->label().' بحسابك الموجود.');
        }

        $user = User::query()->create([
            'name' => $remote->getName() ?: Str::before($email, '@'),
            'email' => $email,
            'password' => Str::random(40),
        ]);
        $user->forceFill(['email_verified_at' => now()])->save();

        SocialIdentity::query()->create([
            'user_id' => $user->id,
            'provider' => $provider,
            'provider_user_id' => $remote->getId(),
            'email' => $email,
            'email_verified_at' => now(),
        ]);

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('account.show');
    }

    private function ready(string $provider): SocialProvider
    {
        $setting = SocialProvider::query()->where('provider', $provider)->first();

        abort_unless($setting?->isReady(), 404);

        return $setting;
    }
}
