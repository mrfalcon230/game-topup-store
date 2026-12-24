@extends('layouts.store')

@section('title', 'إتمام الشراء')

@section('content')
    <h1 class="text-2xl font-bold">إتمام الشراء</h1>
    <p class="mt-1 text-sm text-ink-500">بياناتك بتوصل الكود على حسابك في صفحة تتبع الطلب.</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.4fr_1fr]" x-data="checkout()">
        <form method="POST" action="{{ route('checkout.store') }}" class="card p-7">
            @csrf
            <input type="hidden" name="items" :value="JSON.stringify($store.cart.items.map(i => ({ product_id: i.id, quantity: i.quantity })))">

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

            <button class="btn-primary mt-6 w-full">ادفع <span class="whitespace-nowrap"><bdi dir="ltr" class="tabular-nums" x-text="$store.money.format($store.cart.total)"></bdi><bdi dir="ltr" class="text-xs font-medium opacity-80" x-text="$store.money.symbol">ج.م</bdi></span></button>
            <p class="mt-3 text-center text-xs text-ink-500">بالضغط على الدفع أنت موافق على شروط الاستخدام.</p>
        </form>

        <aside class="card h-fit p-6">
            <h2 class="text-base font-bold">الطلب</h2>
            <ul class="mt-4 space-y-3 text-sm">
                <template x-for="item in $store.cart.items" :key="item.id">
                    <li class="flex items-start justify-between gap-3">
                        <div>
                            <p class="font-medium" x-text="item.name"></p>
                            <p class="text-xs text-ink-500" x-text="'الكمية: ' + item.quantity"></p>
                        </div>
                        <span class="font-medium"><span class="whitespace-nowrap "><bdi dir="ltr" class="tabular-nums" x-text="$store.money.format(item.price_minor * item.quantity)"></bdi><bdi dir="ltr" class="text-xs font-medium text-ink-500" x-text="$store.money.symbol">ج.م</bdi></span></span>
                    </li>
                </template>
            </ul>
            <div class="mt-4 flex justify-between border-t border-ink-100 pt-4 text-base font-bold">
                <span>الإجمالي</span>
                <span><span class="whitespace-nowrap "><bdi dir="ltr" class="tabular-nums" x-text="$store.money.format($store.cart.total)"></bdi><bdi dir="ltr" class="text-xs font-medium text-ink-500" x-text="$store.money.symbol">ج.م</bdi></span></span>
            </div>
        </aside>
    </div>

    <script>
        function checkout() {
            return {};
        }
    </script>
@endsection
