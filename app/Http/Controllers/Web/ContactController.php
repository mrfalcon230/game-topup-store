<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\Setting;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * The contact form. It replaces a support address nobody owns: the message
 * lands in the database, shows up under «رسايل العملاء» in the panel, and the
 * visitor gets a receipt line on the page instead of a promise about email.
 */
class ContactController extends Controller
{
    public function create(): View
    {
        return view('pages.contact', [
            'whatsapp' => $this->whatsappNumber(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        // A bot fills every field it can see; a person never fills this one.
        if ((string) $request->input('website', '') !== '') {
            return $this->accepted();
        }

        $data = $request->validate([
            'name' => ['required', 'string', 'min:2', 'max:80'],
            'email' => ['required', 'email', 'max:120'],
            'order_reference' => ['nullable', 'string', 'max:40'],
            'message' => ['required', 'string', 'min:10', 'max:2000'],
        ], [], [
            'name' => 'الاسم',
            'email' => 'الإيميل',
            'order_reference' => 'رقم الأوردر',
            'message' => 'الرسالة',
        ]);

        ContactMessage::create([
            'user_id' => $request->user()?->id,
            'name' => $data['name'],
            'email' => $data['email'],
            'order_reference' => $data['order_reference'] ?? null,
            'message' => $data['message'],
            'status' => ContactMessage::STATUS_NEW,
            'ip' => $request->ip(),
        ]);

        return $this->accepted();
    }

    private function accepted(): RedirectResponse
    {
        return redirect()
            ->route('pages.contact')
            ->with('status', 'وصلتنا رسالتك. هنرد على الإيميل اللي كتبته في نفس يوم العمل.');
    }

    private function whatsappNumber(): ?string
    {
        $digits = preg_replace('/\D+/', '', (string) Setting::get('support_whatsapp', ''));

        return is_string($digits) && strlen($digits) >= 8 ? $digits : null;
    }
}
