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
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-brand-500 bg-brand-50/50 p-4">
                    <input type="radio" name="payment_method" value="card" checked class="h-4 w-4 accent-brand-600">
                    <span class="text-sm font-medium">بطاقة بنكية</span>
                    <span class="ms-auto text-xs text-ink-500">فيزا / ماستركارد</span>
                </label>
                <label class="flex cursor-pointer items-center gap-3 rounded-xl border border-ink-100 p-4">
                    <input type="radio" name="payment_method" value="wallet" class="h-4 w-4 accent-brand-600">
                    <span class="text-sm font-medium">محفظة إلكترونية</span>
                    <span class="ms-auto text-xs text-ink-500">فودافون كاش</span>
                </label>
            </div>

            @error('items')<p class="mt-4 rounded-xl bg-rose-50 p-3 text-sm text-rose-700">{{ $message }}</p>@enderror

            <button class="btn-primary mt-6 w-full">ادفع {{ number_format(0, 2) }}<span x-text="' ' + ($store.cart.total / 100).toFixed(2) + ' ج.م'"></span></button>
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
                        <span class="font-medium" x-text="(item.price_minor * item.quantity / 100).toFixed(2) + ' ج.م'"></span>
                    </li>
                </template>
            </ul>
            <div class="mt-4 flex justify-between border-t border-ink-100 pt-4 text-base font-bold">
                <span>الإجمالي</span>
                <span x-text="($store.cart.total / 100).toFixed(2) + ' ج.م'"></span>
            </div>
        </aside>
    </div>

    <script>
        function checkout() {
            return {};
        }
    </script>
@endsection
