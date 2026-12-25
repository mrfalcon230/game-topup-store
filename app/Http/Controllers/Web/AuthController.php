<?php

namespace App\Http\Controllers\Web;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\FlashErrors;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Symfony\Component\HttpFoundation\Response;

class AuthController extends Controller
{
    use FlashErrors;

    /** Five tries per address and email, then a fifteen minute pause. */
    private const LOGIN_ATTEMPTS = 5;

    private const LOGIN_DECAY_SECONDS = 900;

    /**
     * A wider ceiling per address, so one address cannot walk a list of emails.
     *
     * RULE for every throttle in this app: a limit keyed on an address alone is
     * a flood guard, so its ceiling has to be high. The small limits belong on
     * an identity (email, user, session). Twenty-five was low enough that a
     * cybercafé or one mobile NAT could be locked out of signing in; fifty in
     * fifteen minutes still cannot walk a list of addresses, and it does not
     * punish the people behind one router.
     */
    private const ADDRESS_ATTEMPTS = 50;

    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $key = $this->throttleKey($request, $credentials['email']);
        $addressKey = $this->addressKey($request);

        // The same form signs an admin in, so guessing has to be expensive here
        // exactly as it is on the API. The window itself is the temporary lock:
        // a locked address is refused until it drains, and a successful sign-in
        // clears its own counter.
        foreach ([[$key, self::LOGIN_ATTEMPTS], [$addressKey, self::ADDRESS_ATTEMPTS]] as [$limiterKey, $attempts]) {
            if (RateLimiter::tooManyAttempts($limiterKey, $attempts)) {
                $seconds = RateLimiter::availableIn($limiterKey);

                throw new ThrottleRequestsException(
                    'محاولات دخول كثيرة من المكان نفسه. أعد المحاولة بعد '.max(1, (int) ceil($seconds / 60)).' دقيقة.',
                    headers: ['Retry-After' => $seconds],
                );
            }
        }

        if (! Auth::attempt($credentials, $request->boolean('remember'))) {
            RateLimiter::hit($key, self::LOGIN_DECAY_SECONDS);
            RateLimiter::hit($addressKey, self::LOGIN_DECAY_SECONDS);

            return back()
                ->withErrors(['email' => 'البيانات غير مطابقة.'])
                ->onlyInput('email');
        }

        // Only this email's counter is forgiven: the address-wide ceiling stays
        // as it is, so one working account cannot reset it for the others.
        RateLimiter::clear($key);

        $user = Auth::user();

        if ($user->hasTwoFactorEnabled()) {
            // Password alone is not enough: park the session and ask for the code.
            $userId = $user->id;
            Auth::logout();
            $request->session()->put('two_factor_user_id', $userId);
            $request->session()->regenerate();

            return redirect()->route('two-factor.challenge');
        }

        $request->session()->regenerate();

        return redirect()->intended(
            $user->isAdmin() ? route('admin.dashboard') : route('store.index')
        );
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    /**
     * The sixth sign-up from one address in an hour. 429, not a 302: a monitor
     * that cannot see the refusal cannot tell it from a slow day.
     */
    public function throttledRegister(Request $request): Response
    {
        $errors = $this->flashError($request, 'email', 'جرى تسجيل حسابات كثيرة من الجهاز نفسه. انتظر ساعة ثم أعد المحاولة.');

        return response()->view('auth.register', ['errors' => $errors], 429);
    }

    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            // No `unique` rule: it answers "this email is taken" to anyone who
            // asks, which turns the signup form into a membership oracle.
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', Password::min(8)],
        ]);

        if (User::query()->where('email', $validated['email'])->exists()) {
            // Tell the owner, not the visitor. The page says the same thing
            // either way, so the form reveals nothing.
            Mail::raw(
                'جرى محاولة إنشاء حساب بهذا البريد، وهو مسجل لدينا بالفعل. إن كان هذا أنت، فادخل من صفحة تسجيل الدخول أو اطلب استعادة كلمة المرور.',
                fn ($message) => $message->to($validated['email'])->subject('لديك حساب لدينا بالفعل')
            );

            return redirect()->route('login')->with('status', 'أرسلنا إليك بريدًا. إن كان هذا البريد مسجلًا لدينا فستجد فيه الخطوة التالية.');
        }

        $user = User::create($validated);
        $user->forceFill(['role' => UserRole::Customer])->save();

        Auth::login($user);
        $request->session()->regenerate();

        return redirect()->route('store.index');
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('store.index');
    }

    private function throttleKey(Request $request, string $email): string
    {
        return 'web-login:'.Str::transliterate(Str::lower(trim($email))).'|'.$request->ip();
    }

    private function addressKey(Request $request): string
    {
        return 'web-login-ip:'.$request->ip();
    }
}
