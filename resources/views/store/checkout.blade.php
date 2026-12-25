@extends('layouts.store')

@section('title', 'إتمام الشراء ودفع الأوردر')

@section('content')
    <h1 class="text-2xl font-bold">إتمام الشراء</h1>
    <p class="mt-1 text-sm text-ink-500">بياناتك بتوصل الكود على حسابك في صفحة تتبع الطلب.</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.4fr_1fr]">
        <form method="POST" action="{{ route('checkout.store') }}" class="card p-7">
            @csrf
            {{-- One token per rendered form: a second submit of the same form
                 lands on the order the first one created. --}}
            <input type="hidden" name="checkout_key" value="{{ $checkoutToken }}">
            {{-- Filled by cart.js on load and on every change: the form must
                 still submit something readable when the script has not run. --}}
            <input type="hidden" name="items" data-checkout-items-field value="{{ old('items', '[]') }}">

            <h2 class="text-base font-bold">بيانات العميل</h2>
            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="name">الاسم</label>
                    <input class="input" id="name" name="name" value="{{ old('name', auth()->user()->name) }}" required>
                    @error('name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="email">البريد الإلكتروني</label>
                    <input class="input" id="email" type="email" name="email" value="{{ old('email', auth()->user()->email) }}" required>
                    @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
            </div>

            <h2 class="mt-7 text-base font-bold">كود الخصم</h2>
            <div class="mt-3 flex gap-2">
                <label class="sr-only" for="discount_code">كود الخصم</label>
                <input class="input" id="discount_code" name="discount_code" value="{{ old('discount_code') }}" placeholder="مثال: SAVE10" dir="ltr">
                <span class="self-center text-xs text-ink-500">بيتخصم قبل الدفع</span>
            </div>
            @error('discount_code')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror

            @if ($walletBalance->minor > 0)
                {{-- The controller could spend store credit from day one, but
                     there was no way to ask for it: a customer with a balance
                     had to pay the gateway instead. --}}
                <h2 class="mt-7 text-base font-bold">رصيد المحفظة</h2>
                <label class="mt-3 flex cursor-pointer items-start gap-3 rounded-xl border border-ink-100 p-4 hover:border-brand-500 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50/50">
                    <input type="checkbox" name="use_wallet" value="1" class="mt-0.5 h-4 w-4 accent-brand-600" @checked(old('use_wallet'))>
                    <span class="text-sm">
                        استخدم رصيدي
                        <b class="block font-bold"><x-price :minor="$walletBalance->minor" :currency="$walletBalance->currency" :convert="false" /></b>
                        <span class="mt-0.5 block text-xs text-ink-500">هيتخصم من الإجمالي، وأي باقي يتدفع من البوابة.</span>
                    </span>
                </label>
            @endif

            <h2 class="mt-7 text-base font-bold">طريقة الدفع</h2>
            <div class="mt-3 space-y-2">
                @forelse ($gateways as $key => $label)
                    <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-ink-100 p-4 hover:border-brand-500 has-[:checked]:border-brand-500 has-[:checked]:bg-brand-50/50">
                        <input type="radio" name="gateway" value="{{ $key }}" class="h-4 w-4 accent-brand-600" @checked($loop->first)>
                        <span class="text-sm font-medium">{{ $label }}</span>
                        <span class="ms-auto text-xs text-ink-500">آمن</span>
                    </label>
                @empty
                    <p class="rounded-xl border border-amber-100 bg-amber-50 p-4 text-sm text-amber-800">
                        مفيش بوابة دفع متاحة دلوقتي. البائع محتاج يضبط مفاتيح بوابة من لوحة التحكم ويعدّي اختبار الاتصال.
                    </p>
                @endforelse
            </div>

            @php
                // Per-line errors arrive as items.0.quantity, items.3.product_id.
                // The template used to print @error('items') only, so a bad
                // quantity bounced the shopper back with no message at all.
                $lineErrors = collect($errors->getBag('default')->getMessages())
                    ->filter(fn ($messages, $key) => str_starts_with((string) $key, 'items'))
                    ->flatten();
            @endphp
            @if ($lineErrors->isNotEmpty())
                <div class="mt-4 rounded-xl border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700">
                    <p class="font-medium">مش قادرين نكمّل الطلب:</p>
                    <ul class="mt-1 list-inside list-disc space-y-1">
                        @foreach ($lineErrors as $message)
                            <li>{{ $message }}</li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <button class="btn-primary mt-6 w-full">ادفع <span class="whitespace-nowrap"><span class="tabular-nums" dir="ltr" data-cart-total>0.00</span> <span class="text-xs font-medium opacity-80">ج.م</span></span></button>
            <p class="mt-3 text-center text-xs text-ink-500">بالضغط على الدفع أنت موافق على شروط الاستخدام.</p>
        </form>

        <aside class="card h-fit p-6">
            <h2 class="text-base font-bold">الطلب</h2>
            <ul class="mt-4 space-y-3 text-sm" data-checkout-items></ul>
            <div class="mt-4 flex justify-between border-t border-ink-100 pt-4 text-base font-bold">
                <span>الإجمالي</span>
                <span><span class="whitespace-nowrap tabular-nums" dir="ltr" data-cart-total>0.00</span> <span class="text-xs font-medium text-ink-500">ج.م</span></span>
            </div>
        </aside>
    </div>

@endsection
