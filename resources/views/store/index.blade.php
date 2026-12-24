@extends('layouts.store')

@section('title', 'المنتجات')

@section('content')
    <section class="card overflow-hidden">
        <div class="grid gap-6 bg-gradient-to-l from-brand-50 to-white p-8 md:grid-cols-[1.4fr_1fr] md:p-10">
            <div>
                <span class="badge bg-brand-100 text-brand-700">تسليم فوري</span>
                <h1 class="mt-4 text-3xl font-bold leading-tight md:text-4xl">شحن ألعاب وبطاقات رقمية<br>في دقيقة واحدة</h1>
                <p class="mt-3 max-w-lg text-ink-500">اشحن رصيد PlayStation و Xbox و Steam و Google Play، وهنوصلك الكود على طول بعد تأكيد الدفع.</p>
                <div class="mt-6 flex flex-wrap gap-3">
                    <a href="#products" class="btn-primary">اتفرج على المنتجات</a>
                    <a href="{{ route('cart.index') }}" class="btn-ghost">السلة</a>
                </div>
            </div>
            <dl class="grid grid-cols-2 gap-3 self-center">
                <div class="card p-4"><dt class="text-xs text-ink-500">متوسط التسليم</dt><dd class="mt-1 text-xl font-bold">٤٠ ثانية</dd></div>
                <div class="card p-4"><dt class="text-xs text-ink-500">منتجات متاحة</dt><dd class="mt-1 text-xl font-bold">{{ $products->total() }}</dd></div>
                <div class="card p-4"><dt class="text-xs text-ink-500">طرق دفع</dt><dd class="mt-1 text-xl font-bold">٣</dd></div>
                <div class="card p-4"><dt class="text-xs text-ink-500">دعم</dt><dd class="mt-1 text-xl font-bold">٢٤/٧</dd></div>
            </dl>
        </div>
    </section>

    <section id="products" class="mt-8">
        <div class="flex flex-wrap items-end justify-between gap-4">
            <div>
                <h2 class="text-xl font-bold">المنتجات</h2>
                <p class="mt-1 text-sm text-ink-500">كل الأسعار بالجنيه المصري.</p>
            </div>

            <form method="GET" class="flex flex-wrap items-center gap-2" id="platforms">
                <input type="search" name="q" value="{{ request('q') }}" placeholder="ابحث بالاسم أو المنصة" class="input w-56">
                <select name="platform" class="input w-40" onchange="this.form.submit()">
                    <option value="">كل المنصات</option>
                    @foreach ($platforms as $platform)
                        <option value="{{ $platform }}" @selected(request('platform') === $platform)>{{ $platform }}</option>
                    @endforeach
                </select>
                <button class="btn-primary">بحث</button>
            </form>
        </div>

        <div class="mt-5 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
            @forelse ($products as $product)
                <article class="card flex flex-col p-5">
                    <div class="flex items-start justify-between gap-3">
                        <div class="grid h-11 w-11 place-items-center rounded-xl bg-ink-50 text-brand-600">
                            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8"><rect x="3" y="4" width="18" height="16" rx="3"/><path d="M8 12h8M12 8v8" stroke-linecap="round"/></svg>
                        </div>
                        @if ($product->available_codes_count > 0)
                            <span class="badge bg-emerald-50 text-emerald-700">متاح {{ $product->available_codes_count }}</span>
                        @else
                            <span class="badge bg-ink-100 text-ink-500">خلص</span>
                        @endif
                    </div>

                    <h3 class="mt-4 text-base font-bold leading-7">
                        <a href="{{ route('store.show', $product) }}" class="hover:text-brand-600">{{ $product->name }}</a>
                    </h3>
                    <p class="mt-1 text-xs text-ink-500">{{ $product->platform }} · {{ $product->region }}</p>

                    <div class="mt-4 flex items-end justify-between">
                        <p class="text-lg font-bold">{{ number_format($product->price_minor / 100, 2) }} <span class="text-xs font-medium text-ink-500">ج.م</span></p>
                        <div class="flex gap-2">
                            <a href="{{ route('store.show', $product) }}" class="btn-ghost !px-3 !py-2 text-xs">تفاصيل</a>
                            <button
                                type="button"
                                class="btn-primary !px-3 !py-2 text-xs"
                                @disabled($product->available_codes_count === 0)
                                @click="$store.cart.add({ id: {{ $product->id }}, name: @js($product->name), price_minor: {{ $product->price_minor }}, platform: @js($product->platform) })"
                            >أضف للسلة</button>
                        </div>
                    </div>
                </article>
            @empty
                <div class="card col-span-full p-10 text-center text-ink-500">مفيش منتجات مطابقة للبحث.</div>
            @endforelse
        </div>

        <div class="mt-6">{{ $products->links() }}</div>
    </section>
@endsection
