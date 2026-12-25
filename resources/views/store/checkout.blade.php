@extends('layouts.store')

@section('title', __('pages.checkout.title'))

@section('content')
    <h1 class="text-2xl font-bold">{{ __('pages.checkout.heading') }}</h1>
    <p class="mt-1 text-sm s-mid">{{ __('pages.checkout.lead') }}</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <form method="POST" action="{{ route('checkout.store') }}" enctype="multipart/form-data" class="card p-7">
            @csrf
            {{-- One token per rendered form: a second submit of the same form
                 lands on the order the first one created. --}}
            <input type="hidden" name="checkout_key" value="{{ $checkoutToken }}">
            {{-- Filled by cart.js on load and on every change: the form must
                 still submit something readable when the script has not run. --}}
            <input type="hidden" name="items" data-checkout-items-field value="{{ old('items', '[]') }}">

            <h2 class="text-base font-bold">{{ __('pages.checkout.customer') }}</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="name">{{ __('pages.auth.name') }}</label>
                    <input class="input" id="name" name="name" value="{{ old('name', auth()->user()->name) }}" required>
                    @error('name')<p class="mt-1 text-xs s-off">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="email">{{ __('pages.auth.email') }}</label>
                    <input class="input" id="email" type="email" name="email" value="{{ old('email', auth()->user()->email) }}" required>
                    @error('email')<p class="mt-1 text-xs s-off">{{ $message }}</p>@enderror
                </div>
            </div>

            <h2 class="mt-7 text-base font-bold">{{ __('pages.checkout.discount') }}</h2>
            <div class="mt-3 flex gap-2">
                <label class="sr-only" for="discount_code">{{ __('pages.checkout.discount') }}</label>
                <input class="input" id="discount_code" name="discount_code" value="{{ old('discount_code') }}" placeholder="{{ __('pages.checkout.discount_placeholder') }}" dir="ltr">
                <span class="self-center text-xs s-mid">{{ __('pages.checkout.discount_hint') }}</span>
            </div>
            @error('discount_code')<p class="mt-1 text-xs s-off">{{ $message }}</p>@enderror

            @if ($walletBalance->minor > 0)
                {{-- The controller could spend store credit from day one, but
                     there was no way to ask for it: a customer with a balance
                     had to pay the gateway instead. --}}
                <h2 class="mt-7 text-base font-bold">{{ __('pages.checkout.wallet') }}</h2>
                <label class="mt-3 flex cursor-pointer items-start gap-3 rounded-xl border s-line p-4 s-brand-line-hover s-choice">
                    <input type="checkbox" name="use_wallet" value="1" class="mt-0.5 h-4 w-4 accent-brand-600" @checked(old('use_wallet'))>
                    <span class="text-sm">
                        {{ __('pages.checkout.use_wallet') }}
                        <b class="block font-bold"><x-price :minor="$walletBalance->minor" :currency="$walletBalance->currency" :convert="false" /></b>
                        <span class="mt-0.5 block text-xs s-mid">{{ __('pages.checkout.wallet_hint') }}</span>
                    </span>
                </label>
            @endif

            <h2 class="mt-7 text-base font-bold">{{ __('pages.checkout.payment') }}</h2>
            <div class="mt-3 space-y-2">
                @forelse ($gateways as $key => $label)
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border s-line p-4 s-brand-line-hover s-choice">
                        <input type="radio" name="gateway" value="{{ $key }}" class="h-4 w-4 accent-brand-600" @checked($loop->first)>
                        <span class="text-sm font-medium">{{ $label }}</span>
                        <span class="ms-auto text-xs s-mid">{{ __('pages.checkout.secure') }}</span>
                    </label>
                @empty
                    <p class="rounded-xl border s-warn-line s-warn-soft p-4 text-sm s-warn">
                        {{ __('pages.checkout.no_gateway') }}
                    </p>
                @endforelse
            </div>

            @if ($manualMethods->isNotEmpty())
                <h2 class="mt-7 text-base font-bold">{{ __('pages.checkout.manual_title') }}</h2>
                <div class="mt-3 space-y-2">
                    @foreach ($manualMethods as $method)
                        <label class="block cursor-pointer rounded-xl border s-line p-4 s-brand-line-hover s-choice">
                            <span class="flex items-center gap-3">
                                <input type="radio" name="payment_method_id" value="{{ $method->id }}" class="h-4 w-4 accent-brand-600">
                                <span class="text-sm font-medium">{{ $method->name }}</span>
                                @if ($method->logoUrl())
                                    <img src="{{ $method->logoUrl() }}" alt="" width="24" height="24" class="ms-auto h-6 w-6 rounded object-contain">
                                @endif
                            </span>
                            <span class="mt-2 block text-xs s-mid">{{ __('pages.checkout.manual_lead', ['method' => $method->name]) }}</span>
                            <span class="mt-2 grid gap-1 text-xs s-mid">
                                <span>{{ __('pages.checkout.manual_number') }}: <b class="font-mono" dir="ltr">{{ $method->account_number }}</b></span>
                                <span>{{ __('pages.checkout.manual_name') }}: <b>{{ $method->account_name }}</b></span>
                                @if ($method->instructions)
                                    <span>{{ __('pages.checkout.manual_instructions') }}: {{ $method->instructions }}</span>
                                @endif
                            </span>
                            @if ($method->qrUrl())
                                <img src="{{ $method->qrUrl() }}" alt="" width="96" height="96" class="mt-2 h-24 w-24 rounded-lg object-contain">
                            @endif
                        </label>
                    @endforeach
                </div>

                <div class="mt-3 grid gap-3 sm:grid-cols-2">
                    <label class="text-xs s-mid">{{ __('pages.checkout.receipt') }}
                        <input type="file" name="receipt" accept="image/jpeg,image/png,application/pdf" class="input mt-1 w-full">
                        <span class="mt-1 block s-low">{{ __('pages.checkout.receipt_hint') }}</span>
                        @error('receipt') <span class="text-red-600">{{ $message }}</span> @enderror
                    </label>
                    <label class="text-xs s-mid">{{ __('pages.checkout.transaction_ref') }}
                        <input name="reference" value="{{ old('reference') }}" class="input mt-1 w-full font-mono" inputmode="numeric">
                        <span class="mt-1 block s-low">{{ __('pages.checkout.transaction_ref_hint') }}</span>
                    </label>
                </div>
            @endif

            @php
                // Per-line errors arrive as items.0.quantity, items.3.product_id.
                // The template used to print @error('items') only, so a bad
                // quantity bounced the shopper back with no message at all.
                $lineErrors = collect($errors->getBag('default')->getMessages())
                    ->filter(fn ($messages, $key) => str_starts_with((string) $key, 'items'))
                    ->flatten();
            @endphp
            @if ($lineErrors->isNotEmpty())
                <div class="mt-4 rounded-xl border s-off-line s-off-soft p-3 text-sm s-off">
                    <p class="font-medium">{{ __('pages.checkout.line_errors') }}</p>
                    <ul class="mt-1 list-inside list-disc space-y-1">
                        @foreach ($lineErrors as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <button class="btn-primary mt-6 w-full">{{ __('pages.checkout.pay') }} <span class="whitespace-nowrap"><span class="tabular-nums" dir="ltr" data-cart-total>0.00</span> <span class="text-xs font-medium opacity-80">{{ __('shop.common.currency_egp') }}</span></span></button>
            <p class="mt-3 text-center text-xs s-mid">{{ __('pages.checkout.terms_note') }}</p>
        </form>

        <aside class="card h-fit p-6">
            <h2 class="text-base font-bold">{{ __('pages.checkout.order_summary') }}</h2>
            <ul class="mt-4 space-y-3 text-sm" data-checkout-items></ul>
            <div class="mt-4 flex justify-between border-t s-line pt-4 text-base font-bold">
                <span>{{ __('pages.checkout.total') }}</span>
                <span><span class="whitespace-nowrap tabular-nums" dir="ltr" data-cart-total>0.00</span> <span class="text-xs font-medium s-mid">{{ __('shop.common.currency_egp') }}</span></span>
            </div>
        </aside>
    </div>

@endsection
