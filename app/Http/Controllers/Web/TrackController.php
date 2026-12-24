<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\Order;
use Illuminate\Contracts\View\View;
use Illuminate\Http\Request;

/**
 * Public order tracking: an order number plus the email or phone it was placed
 * with. A wrong number and a wrong email give the same answer, so the page can
 * never be used to fish for someone else's order.
 */
class TrackController extends Controller
{
    private const NOT_FOUND = 'مفيش أوردر بالبيانات دي. راجع رقم الأوردر والإيميل أو التليفون.';

    public function show(): View
    {
        return view('store.track', ['order' => null]);
    }

    public function lookup(Request $request): View
    {
        $validated = $request->validate([
            'reference' => ['required', 'string', 'max:40'],
            'contact' => ['required', 'string', 'max:120'],
        ]);

        $contact = trim($validated['contact']);
        $reference = mb_strtoupper(trim($validated['reference']));

        $order = Order::query()
            ->where('reference', $reference)
            ->where(function ($query) use ($contact): void {
                $query->whereHas('user', fn ($user) => $user->whereRaw('lower(email) = ?', [mb_strtolower($contact)]))
                    ->orWhere('contact_phone', $contact);
            })
            ->with(['items', 'statusEvents'])
            ->first();

        if ($order === null) {
            return view('store.track', [
                'order' => null,
                'error' => self::NOT_FOUND,
                'reference' => $reference,
            ]);
        }

        return view('store.track', ['order' => $order, 'reference' => $reference]);
    }
}
