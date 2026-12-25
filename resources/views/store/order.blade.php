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
            <p class="mt-1 text-sm text-ink-500">{{ __('pages.order.reference_label') }} <span class="font-mono font-medium text-ink-900">{{ $order->reference }}</span></p>
        </div>
        <span @class([
                'badge',
                'bg-amber-50 text-amber-700' => $order->status->value === 'pending',
                'bg-emerald-50 text-emerald-700' => $order->status->value === 'paid',
                'bg-emerald-100 text-emerald-800' => $order->status->value === 'fulfilled',
                'bg-ink-100 text-ink-500' => in_array($order->status->value, ['cancelled', 'refunded']),
            ]){{ match ($order->status->value) {
                'fulfilled' => __('pages.order.status_fulfilled'),
                'paid' => __('pages.order.status_paid'),
                'pending' => __('pages.order.status_pending'),
                default => $order->status->value,
            } }}</span>
    </div>

    <section class="card mt-5 p-6">
        <ol class="grid gap-3 sm:grid-cols-3">
            @foreach ($steps as $key => $label)
                @php $index = array_search($key, array_keys($steps)); @endphp
                <li class="rounded-xl border p-4 {{ $index <= $currentIndex ? 'border-brand-500 bg-brand-50/40' : 'border-ink-100' }}">
                    <p class="text-xs {{ $index <= $currentIndex ? 'text-brand-700' : 'text-ink-500' }}">{{ __('pages.order.step', ['number' => $index + 1]) }}</p>
                    <p class="mt-1 font-bold">{{ $label }}</p>
                    <p class="mt-1 text-xs text-ink-500">
                        @if ($key === 'pending' && $order->created_at) {{ $order->created_at->format('Y-m-d H:i') }}
                        @elseif ($key === 'paid' && $order->paid_at) {{ $order->paid_at->format('Y-m-d H:i') }}
                        @elseif ($key === 'fulfilled' && $order->fulfilled_at) {{ $order->fulfilled_at->format('Y-m-d H:i') }}
                        @else — @endif
                    </p>
                </li>
            @endforeach
        </ol>
    </section>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <section class="card overflow-hidden">
            {{-- A top-up order has no codes to show: the balance went to the
                 account whose ID the buyer typed. --}}
            @php $__hasTopup = $order->items->contains(fn ($item) => $item->player_id !== null); @endphp
            <h2 class="border-b border-ink-100 px-6 py-4 text-base font-bold">
                {{ $__hasTopup ? __('shop.topup.account_line') : __('pages.order.codes') }}
            </h2>

            @if ($order->status->value === 'fulfilled')
                <div class="divide-y divide-ink-100">
                    @foreach ($order->items as $item)
                        @foreach ($item->codes as $code)
                            <div class="flex items-center justify-between gap-4 px-6 py-4">
                                <div>
                                    <p class="text-sm font-medium">{{ $item->product_name }}</p>
                                    <p class="mt-0.5 text-xs text-ink-500">{{ __('pages.order.delivered_at', ['time' => $code->sold_at?->format('Y-m-d H:i')]) }}</p>
                                </div>
                                <code class="rounded-lg bg-ink-50 px-3 py-2 font-mono text-sm tracking-wider">{{ $code->code }}</code>
                            </div>
                        @endforeach
                    @endforeach
                </div>
            @elseif ($order->status->value === 'processing')
                <div class="px-6 py-10 text-center">
                    <p class="text-sm font-bold text-amber-800">{{ __('pages.order.processing') }}</p>
                    <p class="mt-1 text-sm text-ink-500">{{ $order->fulfilment_note ?: __('pages.order.processing_note') }}</p>
                </div>
            @else
                <div class="px-6 py-10 text-center">
                    <p class="text-sm text-ink-500">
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
                        <button class="btn-ghost text-rose-700">{{ __('pages.order.cancel') }}</button>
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
                            <p class="text-xs text-ink-500">{{ __('pages.order.quantity', ['count' => $item->quantity]) }}</p>
                        </div>
                        <span class="font-medium"><x-price :minor="$item->line_total_minor" :currency="$order->currency" :convert="false" /></span>
                    </li>
                @endforeach
            </ul>
            <div class="mt-4 flex justify-between border-t border-ink-100 pt-4 text-base font-bold">
                <span>{{ __('pages.order.total') }}</span>
                <span><x-price :minor="$order->total_minor" :currency="$order->currency" :convert="false" /></span>
            </div>
            @if ($order->payment)
                <p class="mt-4 rounded-xl bg-ink-50 p-3 text-xs text-ink-500">
                    {{ __('pages.order.payment_line', ['provider' => $order->payment->provider, 'status' => $order->payment->status->value]) }}
                </p>
            @endif
        </aside>
    </div>
@endsection
