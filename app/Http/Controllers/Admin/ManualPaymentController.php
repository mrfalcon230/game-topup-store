<?php

namespace App\Http\Controllers\Admin;

use App\Enums\Currency;
use App\Http\Controllers\Controller;
use App\Models\PaymentMethod;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;

/**
 * Wallet numbers and bank accounts the shopper transfers to by hand. Each one
 * carries the limits and fees the checkout applies.
 */
class ManualPaymentController extends Controller
{
    public function index(): View
    {
        return view('admin.manual-payments.index', [
            'methods' => PaymentMethod::query()
                ->withCount('receipts')
                ->orderBy('sort')
                ->orderBy('id')
                ->paginate(20),
        ]);
    }

    public function create(): View
    {
        return view('admin.manual-payments.form', [
            'method' => new PaymentMethod(['fee_type' => PaymentMethod::FEE_NONE, 'is_active' => true, 'currency' => Currency::EGP->value]),
            'currencies' => Currency::cases(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $method = PaymentMethod::query()->create($this->validated($request));

        return redirect()
            ->route('admin.manual-payments.index')
            ->with('status', __('admin.manual_payments.save_done'));
    }

    public function edit(PaymentMethod $method): View
    {
        return view('admin.manual-payments.form', [
            'method' => $method,
            'currencies' => Currency::cases(),
        ]);
    }

    public function update(Request $request, PaymentMethod $method): RedirectResponse
    {
        $method->update($this->validated($request, $method));

        return redirect()
            ->route('admin.manual-payments.index')
            ->with('status', __('admin.manual_payments.save_done'));
    }

    public function destroy(PaymentMethod $method): RedirectResponse
    {
        // The receipts are the record of money that moved; a method with any is
        // kept so those receipts still say what they were paid through.
        if ($method->receipts()->exists()) {
            return back()->withErrors(['method' => __('admin.manual_payments.delete_note')]);
        }

        foreach ([$method->logo_path, $method->qr_path] as $path) {
            if ($path !== null) {
                Storage::disk('public')->delete($path);
            }
        }

        $method->delete();

        return redirect()
            ->route('admin.manual-payments.index')
            ->with('status', __('admin.manual_payments.delete_done'));
    }

    /**
     * @return array<string, mixed>
     */
    private function validated(Request $request, ?PaymentMethod $method = null): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:120'],
            'account_number' => ['required', 'string', 'max:120'],
            'account_name' => ['required', 'string', 'max:120'],
            'instructions' => ['nullable', 'string', 'max:2000'],
            'currency' => ['required', Rule::enum(Currency::class)],
            'min_amount' => ['nullable', 'numeric', 'min:0'],
            'max_amount' => ['nullable', 'numeric', 'min:0', 'gte:min_amount'],
            'fee_type' => ['required', Rule::in([PaymentMethod::FEE_NONE, PaymentMethod::FEE_PERCENT, PaymentMethod::FEE_FIXED])],
            'fee_value' => ['nullable', 'numeric', 'min:0'],
            'sort' => ['nullable', 'integer', 'min:0', 'max:9999'],
            'is_active' => ['nullable', 'boolean'],
            'logo' => ['nullable', 'image', 'max:2048'],
            'qr' => ['nullable', 'image', 'max:2048'],
        ]);

        $data['min_amount_minor'] = isset($data['min_amount']) && $data['min_amount'] !== null
            ? (int) round(((float) $data['min_amount']) * 100)
            : null;
        $data['max_amount_minor'] = isset($data['max_amount']) && $data['max_amount'] !== null
            ? (int) round(((float) $data['max_amount']) * 100)
            : null;

        unset($data['min_amount'], $data['max_amount']);

        $data['fee_value'] = $data['fee_type'] === PaymentMethod::FEE_NONE ? 0 : ($data['fee_value'] ?? 0);
        $data['sort'] = (int) ($data['sort'] ?? 0);
        $data['is_active'] = $request->boolean('is_active');

        foreach (['logo' => 'logo_path', 'qr' => 'qr_path'] as $field => $column) {
            if ($request->hasFile($field)) {
                if ($method?->{$column} !== null) {
                    Storage::disk('public')->delete($method->{$column});
                }

                $data[$column] = $request->file($field)->store('payment-methods', 'public');
            }

            unset($data[$field]);
        }

        return $data;
    }
}
