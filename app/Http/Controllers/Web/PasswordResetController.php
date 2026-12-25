<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Notifications\PasswordChangedNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;

/**
 * "Forgot password": request a link, then set a new password from it.
 *
 * Two rules shape this page. The request form never says whether an address has
 * an account — the same sentence comes back either way, so it cannot be used to
 * find out who shops here. And a completed reset ends every other session: a
 * password change is what someone does when they think a stranger has their
 * login.
 */
final class PasswordResetController extends Controller
{
    public function showRequest(): View
    {
        return view('auth.forgot-password');
    }

    public function sendLink(Request $request): RedirectResponse
    {
        $request->validate(['email' => ['required', 'email', 'max:255']]);

        Password::sendResetLink($request->only('email'));

        // Whatever the broker answered — sent, throttled, or no such user —
        // the visitor reads the same line.
        return back()->with('status', 'إن كان هذا البريد مسجلًا لدينا فستجد فيه رابطًا لتغيير كلمة المرور. الرابط صالح لمدة ساعة.');
    }

    public function showReset(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    public function reset(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'confirmed', PasswordRule::min(8)],
        ]);

        $status = Password::reset($data, function (User $user, string $password): void {
            $user->forceFill([
                'password' => Hash::make($password),
                // A new remember token kills every "keep me signed in" cookie.
                'remember_token' => Str::random(60),
            ])->save();

            // Sessions live in the database, so the other browsers can be
            // signed out by deleting their rows. The current one survives.
            DB::table('sessions')
                ->where('user_id', $user->id)
                ->when(session()->getId(), fn ($query, $id) => $query->where('id', '!=', $id))
                ->delete();

            $user->notify(new PasswordChangedNotification);
        });

        if ($status === Password::PASSWORD_RESET) {
            return redirect()->route('login')->with('status', 'تم تغيير كلمة المرور. ادخل بكلمة المرور الجديدة.');
        }

        return back()->withErrors([
            'email' => match ($status) {
                Password::INVALID_TOKEN => 'انتهت صلاحية هذا الرابط أو استُخدم من قبل. اطلب رابطًا جديدًا.',
                Password::INVALID_USER => 'البيانات غير صحيحة. اطلب رابطًا جديدًا.',
                default => 'لا يمكننا تغيير كلمة المرور الآن. أعد المحاولة.',
            },
        ])->withInput($request->only('email'));
    }
}
