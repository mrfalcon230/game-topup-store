@extends('layouts.store')

@section('title', $product->name)

@section('content')
    <a href="{{ route('store.index') }}" class="text-sm text-ink-500 hover:text-brand-600">→ رجوع للمنتجات</a>

    <div class="mt-4 grid gap-6 lg:grid-cols-[1.2fr_1fr]">
        <section class="card p-7">
            <div class="flex items-center gap-3">
                <span class="badge bg-ink-50 text-ink-700">{{ $product->platform }}</span>
                <span class="badge bg-ink-50 text-ink-700">منطقة {{ $product->region }}</span>
                @if ($product->available_codes_count > 0)
                    <span class="badge bg-emerald-50 text-emerald-700">متاح {{ $product->available_codes_count }}</span>
                @else
                    <span class="badge bg-ink-100 text-ink-500">خلص</span>
                @endif
            </div>

            <h1 class="mt-4 text-2xl font-bold">{{ $product->name }}</h1>
            <p class="mt-3 leading-8 text-ink-500">{{ $product->description }}</p>

            <div class="mt-6 grid gap-3 sm:grid-cols-3">
                <div class="rounded-xl bg-ink-50 p-4"><p class="text-xs text-ink-500">التسليم</p><p class="mt-1 font-bold">فوري</p></div>
                <div class="rounded-xl bg-ink-50 p-4"><p class="text-xs text-ink-500">الصيغة</p><p class="mt-1 font-bold">كود رقمي</p></div>
                <div class="rounded-xl bg-ink-50 p-4"><p class="text-xs text-ink-500">الاستخدام</p><p class="mt-1 font-bold">مرة واحدة</p></div>
            </div>

            <div class="mt-6 rounded-xl border border-dashed border-ink-100 p-4 text-sm text-ink-500">
                الكود بيوصلك في صفحة تتبع الطلب بمجرد تأكيد الدفع، وممكن تستخدمه على حسابك في {{ $product->platform }}.
            </div>
        </section>

        <aside class="card h-fit p-7">
            <p class="text-xs text-ink-500">السعر</p>
            <p class="mt-1 text-3xl font-bold">{{ number_format($product->price_minor / 100, 2) }} <span class="text-sm font-medium text-ink-500">ج.م</span></p>
            <p class="mt-2 text-xs text-ink-500">شامل كل الرسوم.</p>

            <div class="mt-6 flex flex-col gap-2">
                <button
                    type="button"
                    class="btn-primary w-full"
                    @disabled($product->available_codes_count === 0)
                    @click="$store.cart.add({ id: {{ $product->id }}, name: @js($product->name), price_minor: {{ $product->price_minor }}, platform: @js($product->platform) })"
                >أضف للسلة</button>
                <a href="{{ route('cart.index') }}" class="btn-ghost w-full">روح للسلة</a>
            </div>

            <ul class="mt-6 space-y-2 text-xs text-ink-500">
                <li>• دفع آمن عبر بوابة الدفع.</li>
                <li>• استرجاع خلال ٢٤ ساعة لو الكود مش شغال.</li>
                <li>• دعم على مدار اليوم.</li>
            </ul>
        </aside>
    </div>
@endsection
