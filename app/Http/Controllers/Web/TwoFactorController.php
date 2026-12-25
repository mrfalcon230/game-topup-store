<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\Totp;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * The second factor for the admin account.
 *
 * Enrolment hands back a secret and an otpauth:// URI (the design layer turns
 * that into a QR code); confirming proves the phone has it before the factor is
 * switched on. Sign-in then asks for the code on a separate step, and recovery
 * codes are single-use.
 */
class TwoFactorController extends Controller
{
    /**
     * A six digit code has a million values and a thirty second life, so the
     * only thing that keeps it safe is a hard ceiling on tries. Five wrong
     * codes lock the step for fifteen minutes.
     */
    private const CODE_ATTEMPTS = 5;

    private const CODE_DECAY_SECONDS = 900;

    public function challenge(Request $request): JsonResponse
    {
        abort_unless($request->session()->has('two_factor_user_id'), 404);

        return response()->json([
            'message' => 'هذا الحساب عليه تحقق بخطوتين. أرسل الكود إلى POST '.route('two-factor.verify'),
        ]);
    }

    public function verify(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code' => ['required', 'string', 'max:20'],
        ]);

        $userId = $request->session()->get('two_factor_user_id');

        if ($userId === null) {
            return redirect()->route('login')->withErrors(['code' => 'ابدأ تسجيل الدخول من جديد.']);
        }

        $user = User::query()->findOrFail($userId);

        $key = $this->codeKey($user->id, $request);

        $this->guardAttempts($key);

        if (! $this->codeIsValid($user, $validated['code'])) {
            RateLimiter::hit($key, self::CODE_DECAY_SECONDS);

            throw ValidationException::withMessages(['code' => 'الكود غير صحيح أو انتهت صلاحيته.']);
        }

        RateLimiter::clear($key);
        $request->session()->forget('two_factor_user_id');
        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->intended($user->isAdmin() ? route('admin.dashboard') : route('store.index'));
    }

    public function enable(Request $request): JsonResponse
    {
        $this->confirmPassword($request);

        $user = $request->user();
        $secret = Totp::generateSecret();

        $user->forceFill([
            'two_factor_secret' => $secret,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        return response()->json([
            'secret' => $secret,
            'otpauth_uri' => Totp::provisioningUri($secret, $user->email, (string) config('app.name')),
            'message' => 'امسح الكود بتطبيق المصادقة، ثم أكّد بكود من التطبيق.',
        ]);
    }

    public function confirm(Request $request): JsonResponse
    {
        $validated = $request->validate(['code' => ['required', 'string', 'max:20']]);

        $user = $request->user();

        if (blank($user->two_factor_secret)) {
            throw ValidationException::withMessages(['code' => 'ابدأ التفعيل أولًا.']);
        }

        $key = $this->codeKey($user->id, $request, 'confirm');

        $this->guardAttempts($key);

        if (! Totp::verify($user->two_factor_secret, $validated['code'])) {
            RateLimiter::hit($key, self::CODE_DECAY_SECONDS);

            throw ValidationException::withMessages(['code' => 'الكود غير صحيح. تأكد من ضبط ساعة الهاتف.']);
        }

        RateLimiter::clear($key);

        $codes = Totp::recoveryCodes();

        $user->forceFill([
            'two_factor_confirmed_at' => now(),
            'two_factor_recovery_codes' => $codes,
        ])->save();

        return response()->json([
            'recovery_codes' => $codes,
            'message' => 'تم تفعيل التحقق بخطوتين. احفظ أكواد الاسترجاع هذه — لن تظهر مرة أخرى.',
        ]);
    }

    public function disable(Request $request): JsonResponse
    {
        $this->confirmPassword($request);

        $request->user()->forceFill([
            'two_factor_secret' => null,
            'two_factor_confirmed_at' => null,
            'two_factor_recovery_codes' => null,
        ])->save();

        return response()->json(['message' => 'تم إيقاف التحقق بخطوتين.']);
    }

    public function regenerateRecoveryCodes(Request $request): JsonResponse
    {
        $this->confirmPassword($request);

        $user = $request->user();

        if (! $user->hasTwoFactorEnabled()) {
            throw ValidationException::withMessages(['code' => 'التحقق بخطوتين غير مفعّل.']);
        }

        $codes = Totp::recoveryCodes();
        $user->forceFill(['two_factor_recovery_codes' => $codes])->save();

        return response()->json(['recovery_codes' => $codes]);
    }

    private function codeIsValid(User $user, string $code): bool
    {
        $code = strtoupper(trim($code));

        if ($user->two_factor_secret !== null && Totp::verify($user->two_factor_secret, $code)) {
            return true;
        }

        $codes = $user->two_factor_recovery_codes ?? [];
        $index = array_search($code, $codes, true);

        if ($index === false) {
            return false;
        }

        unset($codes[$index]);
        $user->forceFill(['two_factor_recovery_codes' => array_values($codes)])->save();

        return true;
    }

    private function confirmPassword(Request $request): void
    {
        $request->validate(['password' => ['required', 'string']]);

        if (! Hash::check((string) $request->input('password'), (string) $request->user()->password)) {
            throw ValidationException::withMessages(['password' => 'كلمة المرور غير صحيحة.']);
        }
    }

    private function codeKey(int $userId, Request $request, string $stage = 'verify'): string
    {
        return "two-factor:{$stage}:{$userId}|".$request->ip();
    }

    private function guardAttempts(string $key): void
    {
        if (! RateLimiter::tooManyAttempts($key, self::CODE_ATTEMPTS)) {
            return;
        }

        $seconds = RateLimiter::availableIn($key);

        throw new ThrottleRequestsException(
            'محاولات كثيرة على كود التحقق. أعد المحاولة بعد '.max(1, (int) ceil($seconds / 60)).' دقيقة.',
            headers: ['Retry-After' => $seconds],
        );
    }
}
