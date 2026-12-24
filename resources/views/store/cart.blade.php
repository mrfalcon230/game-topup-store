@extends('layouts.store')

@section('title', 'السلة')

@section('content')
    <h1 class="text-2xl font-bold">السلة</h1>
    <p class="mt-1 text-sm text-ink-500">راجع طلبك قبل الدفع.</p>

    <div class="mt-6 grid gap-6 lg:grid-cols-[1.5fr_1fr]" x-data>
        <section class="card overflow-hidden">
            <template x-if="$store.cart.items.length === 0">
                <div class="p-12 text-center">
                    <p class="text-lg font-bold">السلة فاضية</p>
                    <p class="mt-2 text-sm text-ink-500">اختار منتج من المتجر وابدأ.</p>
                    <a href="{{ route('store.index') }}" class="btn-primary mt-5">روح للمنتجات</a>
                </div>
            </template>

            <table class="w-full text-sm" x-show="$store.cart.items.length > 0">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-5 py-3 text-start font-medium">المنتج</th>
                        <th class="px-3 py-3 text-center font-medium">الكمية</th>
                        <th class="px-3 py-3 text-center font-medium">الإجمالي</th>
                        <th class="px-5 py-3"></th>
                    </tr>
                </thead>
                <tbody>
                    <template x-for="item in $store.cart.items" :key="item.id">
                        <tr class="border-t border-ink-100">
                            <td class="px-5 py-4">
                                <p class="font-medium" x-text="item.name"></p>
                                <p class="mt-0.5 text-xs text-ink-500" x-text="item.platform"></p>
                            </td>
                            <td class="px-3 py-4">
                                <div class="mx-auto flex w-28 items-center justify-center rounded-xl border border-ink-100">
                                    <button class="px-3 py-1.5 text-ink-500" @click="$store.cart.setQuantity(item.id, item.quantity - 1)">−</button>
                                    <input class="w-10 border-0 bg-transparent text-center text-sm outline-none" :value="item.quantity" @change="$store.cart.setQuantity(item.id, $event.target.value)">
                                    <button class="px-3 py-1.5 text-ink-500" @click="$store.cart.setQuantity(item.id, item.quantity + 1)">+</button>
                                </div>
                            </td>
                            <td class="px-3 py-4 text-center font-medium"><span class="whitespace-nowrap "><bdi dir="ltr" class="tabular-nums" x-text="$store.money.format(item.price_minor * item.quantity)"></bdi><bdi dir="ltr" class="text-xs font-medium text-ink-500" x-text="$store.money.symbol">ج.م</bdi></span></td>
                            <td class="px-5 py-4 text-end">
                                <button class="text-xs text-rose-600 hover:underline" @click="$store.cart.remove(item.id)">حذف</button>
                            </td>
                        </tr>
                    </template>
                </tbody>
            </table>
        </section>

        <aside class="card h-fit p-6">
            <h2 class="text-base font-bold">ملخص الطلب</h2>
            <dl class="mt-4 space-y-2 text-sm">
                <div class="flex justify-between"><dt class="text-ink-500">عدد المنتجات</dt><dd x-text="$store.cart.count"></dd></div>
                <div class="flex justify-between"><dt class="text-ink-500">الشحن</dt><dd>رقمي — فوري</dd></div>
                <div class="mt-3 flex justify-between border-t border-ink-100 pt-3 text-base font-bold">
                    <dt>الإجمالي</dt>
                    <dd><span class="whitespace-nowrap "><bdi dir="ltr" class="tabular-nums" x-text="$store.money.format($store.cart.total)"></bdi><bdi dir="ltr" class="text-xs font-medium text-ink-500" x-text="$store.money.symbol">ج.م</bdi></span></dd>
                </div>
            </dl>
            <a href="{{ route('checkout.show') }}" class="btn-primary mt-5 w-full" :class="$store.cart.count === 0 && 'pointer-events-none is-disabled'">إتمام الشراء</a>
            <a href="{{ route('store.index') }}" class="btn-ghost mt-2 w-full">أكمل التسوق</a>
        </aside>
    </div>
@endsection
