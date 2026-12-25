@extends('layouts.store')

@section('title', 'سلة المشتريات — بطاقاتك قبل الدفع')

@section('content')
    <h1 class="text-2xl font-bold">السلة</h1>
    <p class="mt-1 text-sm text-ink-500">راجع طلبك قبل الدفع.</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.5fr_1fr]">
        <section class="card overflow-hidden">
            <div class="p-12 text-center" data-cart-empty hidden>
                <p class="text-lg font-bold">السلة فاضية</p>
                <p class="mt-2 text-sm text-ink-500">اختار منتج من المتجر وابدأ.</p>
                <a href="{{ route('store.index') }}" class="btn-primary mt-5">روح للمنتجات</a>
            </div>

            {{-- On a phone the four columns are wider than the screen; the
                 wrapper scrolls instead of the card clipping the delete link. --}}
            <div class="overflow-x-auto">
            <table class="w-full text-sm" data-cart-table hidden>
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-5 py-3 text-start font-medium">المنتج</th>
                        <th class="px-3 py-3 text-start font-medium" data-cart-id-head hidden>معرف اللاعب</th>
                        <th class="px-3 py-3 text-center font-medium">الكمية</th>
                        <th class="px-3 py-3 text-center font-medium">الإجمالي</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody data-cart-rows></tbody>
            </table>
            </div>
        </section>

        <aside class="card h-fit p-6">
            <h2 class="text-base font-bold">ملخص الطلب</h2>
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-ink-500">عدد المنتجات</dt><dd data-cart-lines>0</dd></div>
                <div class="flex justify-between"><dt class="text-ink-500">الشحن</dt><dd>رقمي — فوري</dd></div>
                <div class="mt-3 flex justify-between border-t border-ink-100 pt-3 text-base font-bold">
                    <dt>الإجمالي</dt>
                    <dd><span class="whitespace-nowrap tabular-nums" dir="ltr" data-cart-total>0.00</span> <span class="text-xs font-medium text-ink-500">ج.م</span></dd>
                </div>
            </dl>
            <a href="{{ route('checkout.show') }}" class="btn-primary mt-5 w-full" data-cart-checkout>إتمام الشراء</a>
            <a href="{{ route('store.index') }}" class="btn-ghost mt-2 w-full">أكمل التسوق</a>
        </aside>
    </div>
@endsection
