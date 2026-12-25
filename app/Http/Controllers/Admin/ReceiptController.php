<?php

namespace App\Http\Controllers\Admin;

use App\Enums\ReceiptStatus;
use App\Http\Controllers\Controller;
use App\Models\PaymentReceipt;
use App\Services\ManualPaymentService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/** The review queue: every receipt a shopper uploaded, waiting for a person. */
class ReceiptController extends Controller
{
    public function index(Request $request): View
    {
        $filter = $request->string('status')->toString();
        $status = ReceiptStatus::tryFrom($filter);

        return view('admin.receipts.index', [
            'receipts' => PaymentReceipt::query()
                ->with(['order.user', 'reviewer'])
                ->when($status !== null, fn ($query) => $query->where('status', $status))
                ->orderByRaw("case when status = 'pending' then 0 else 1 end")
                ->latest('id')
                ->paginate(20)
                ->withQueryString(),
            'filter' => $status?->value ?? 'all',
            'pendingCount' => PaymentReceipt::query()->where('status', ReceiptStatus::Pending)->count(),
        ]);
    }

    public function approve(Request $request, PaymentReceipt $receipt, ManualPaymentService $manual): RedirectResponse
    {
        abort_unless($receipt->status === ReceiptStatus::Pending, 403);

        $manual->approve($receipt, $request->user());

        return back()->with('status', __('admin.receipts.approve_done'));
    }

    public function reject(Request $request, PaymentReceipt $receipt, ManualPaymentService $manual): RedirectResponse
    {
        abort_unless($receipt->status === ReceiptStatus::Pending, 403);

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:500'],
        ]);

        $manual->reject($receipt, $request->user(), $validated['reason']);

        return back()->with('status', __('admin.receipts.reject_done'));
    }
}
