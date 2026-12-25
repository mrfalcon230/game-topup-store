@extends('layouts.store')

@section('title', __('pages.order.track_title') . ' ' . $order->reference)

@section('content')
    @php
        $steps = [
            'pending' => __('pages.order.step_pending'),
            'paid' => __('pages.order.step_paid'),
            'processing' => __('pages.order.step_processing'),
            'fulfilled' => __('pages.order.step_fulfilled'),
        ];
        $currentIndex = match ($order->status->value) {
            'pending' => 0,
            'paid' => 1,
            'fulfilled' => 2,
            default => 0,
        };
    @endphp

    <div class="flex flex-wrap items-center justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">{{ __('pages.order.track_title') }}</h1>
            <p class="mt-1 text-sm s-mid">{{ __('pages.order.reference_label') }} <span class="font-mono font-medium s-fg">{{ $order->reference }}</span></p>
        </div>
        <span @class([
                'badge',
                's-warn-soft s-warn' => $order->status->value === 'pending',
                's-ok-soft s-ok' => $order->status->value === 'paid',
                's-ok-soft s-ok' => $order->status->value === 'fulfilled',
                's-sunken s-mid' => in_array($order->status->value, ['cancelled', 'refunded']),
            ]){{ match ($order->status->value) {
                'fulfilled' => __('pages.order.status_fulfilled'),
                'paid' => __('pages.order.status_paid'),
                'pending' => __('pages.order.status_pending'),
                'awaiting_review' => __('pages.order.awaiting_review'),
                'rejected' => __('pages.order.rejected'),
                default => $order->status->value,
            } }}</span>
    </div>

    <section class="card mt-5 p-6">
        <ol class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
            @foreach ($steps as $key => $label)
                @php $index = array_search($key, array_keys($steps)); @endphp
                <li class="rounded-xl border p-4 {{ $index <= $currentIndex ? 's-brand-line s-brand-soft' : 's-line' }}">
                    <p class="text-xs {{ $index <= $currentIndex ? 's-brand-fg' : 's-mid' }}">{{ __('pages.order.step', ['number' => $index + 1]) }}</p>
                    <p class="mt-1 font-bold">{{ $label }}</p>
                    <p class="mt-1 text-xs s-mid">
                        @if ($key === 'pending' && $order->created_at) {{ $order->created_at->format('Y-m-d H:i') }}
                        @elseif ($key === 'paid' && $order->paid_at) {{ $order->paid_at->format('Y-m-d H:i') }}
                        @elseif ($key === 'fulfilled' && $order->fulfilled_at) {{ $order->fulfilled_at->format('Y-m-d H:i') }}
                        @else — @endif
                    </p>
                </li>
            @endforeach
        </ol>
    </section>

    @if (in_array($order->status->value, ['awaiting_review', 'rejected'], true))
        @php $receipt = $order->latestReceipt(); @endphp
        <section class="card mt-5 p-6">
            <h2 class="text-base font-bold">
                {{ $order->status->value === 'rejected' ? __('pages.order.rejected') : __('pages.order.awaiting_review') }}
            </h2>
            <p class="mt-1 text-sm s-mid">
                {{ $order->status->value === 'rejected' ? __('pages.order.rejected_note') : __('pages.order.awaiting_review_note') }}
            </p>

            @if ($receipt !== null)
                <p class="mt-3 text-xs s-mid">
                    {{ $receipt->method_name }}
                    @if ($receipt->reference)
                        <span class="font-mono" dir="ltr">{{ $receipt->reference }}</span>
                    @endif
                </p>
            @endif

            @if ($order->status->value === 'rejected' && $receipt?->rejection_reason)
                <p class="mt-3 rounded-xl border s-line p-3 text-sm">
                    <b>{{ __('pages.order.rejection_reason') }}:</b> {{ $receipt->rejection_reason }}
                </p>
            @endif

            @if ($order->status->value === 'rejected' && $manualMethods->isNotEmpty())
                <form method="POST" action="{{ route('orders.receipt', $order) }}" enctype="multipart/form-data" class="mt-4 grid gap-4">
                    @csrf
                    <label class="text-xs s-mid">{{ __('pages.checkout.choose_method') }}
                        <select name="payment_method_id" class="input mt-1 w-full">
                            @foreach ($manualMethods as $method)
                                <option value="{{ $method->id }}">{{ $method->name }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-xs s-mid">{{ __('pages.checkout.transaction_ref') }}
                        <input name="reference" class="input mt-1 w-full font-mono" inputmode="numeric">
                        <span class="mt-1 block s-mid">{{ __('pages.checkout.transaction_ref_hint') }}</span>
                    </label>
                    <label class="text-xs s-mid">{{ __('pages.checkout.receipt') }}
                        <input type="file" name="receipt" accept="image/jpeg,image/png,application/pdf" class="input mt-1 w-full" required>
                        <span class="mt-1 block s-mid">{{ __('pages.checkout.receipt_hint') }}</span>
                        @error('receipt') <span class="mt-1 block s-off">{{ $message }}</span> @enderror
                    </label>
                    <div>
                        <button class="btn-primary w-full sm:w-auto">{{ __('pages.order.upload_again') }}</button>
                    </div>
                </form>
            @endif
        </section>
    @endif

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <section class="card overflow-hidden">
            {{-- A top-up order has no codes to show: the balance went to the
                 account whose ID the buyer typed. --}}
            @php $__hasTopup = $order->items->contains(fn ($item) => $item->player_id !== null); @endphp
            <h2 class="border-b s-line px-6 py-4 text-base font-bold">
                {{ $__hasTopup ? __('shop.topup.account_line') : __('pages.order.codes') }}
            </h2>

            @if ($order->status->value === 'fulfilled')
                <div class="divide-y s-divide">
                    @foreach ($order->items as $item)
                        @foreach ($item->codes as $code)
                            <div class="flex items-center justify-between gap-4 px-6 py-4">
                                <div>
                                    <p class="text-sm font-medium">{{ $item->product_name }}</p>
                                    <p class="mt-0.5 text-xs s-mid">{{ __('pages.order.delivered_at', ['time' => $code->sold_at?->format('Y-m-d H:i')]) }}</p>
                                </div>
                                <code class="rounded-lg s-panel px-3 py-2 font-mono text-sm tracking-wider">{{ $code->code }}</code>
                            </div>
                        @endforeach
                    @endforeach
                </div>
            @elseif ($order->status->value === 'processing')
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-bold s-warn">{{ __('pages.order.processing') }}</p>
                    <p class="mt-1 text-sm s-mid">{{ $order->fulfilment_note ?: __('pages.order.processing_note') }}</p>
                </div>
            @else
                <div class="px-6 py-10 text-center">
                    <p class="text-sm s-mid">
                        {{ $__hasTopup
                            ? __('pages.order.topup_waiting')
                            : __('pages.order.codes_waiting') }}
                    </p>

                    {{-- Cancelling is the customer's own decision while the
                         money is not in yet, and it puts the stock back now
                         instead of whenever the scheduler next runs. --}}
                    <form method="POST" action="{{ route('orders.cancel', $order) }}" class="mt-4"
                          data-confirm="{{ __('pages.order.cancel_confirm', ['reference' => $order->reference]) }}">
                        @csrf
                        <button class="btn-ghost s-off">{{ __('pages.order.cancel') }}</button>
                    </form>
                </div>
            @endif
        </section>

        <aside class="card h-fit p-6">
            <h2 class="text-base font-bold">{{ __('pages.order.details') }}</h2>
            <ul class="mt-4 space-y-3 text-sm">
                @foreach ($order->items as $item)
                    <li class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-medium">{{ $item->product_name }}</p>
                            <p class="text-xs s-mid">{{ __('pages.order.quantity', ['count' => $item->quantity]) }}</p>
                        </div>
                        <span class="font-medium"><x-price :minor="$item->line_total_minor" :currency="$order->currency" :convert="false" /></span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4 flex justify-between border-t s-line pt-4 text-base font-bold">
                <span>{{ __('pages.order.total') }}</span>
                <span><x-price :minor="$order->total_minor" :currency="$order->currency" :convert="false" /></span>
            </div>
            @if ($order->payment)
                <p class="mt-4 rounded-xl s-panel p-3 text-xs s-mid">
                    {{ __('pages.order.payment_line', ['provider' => $order->payment->provider, 'status' => $order->payment->status->value]) }}
                </p>
            @endif
        </aside>
    </div>
@endsection
