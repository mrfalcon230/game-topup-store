@extends('layouts.admin')

@section('title', 'لوحة التحكم')
@section('heading', 'لوحة التحكم')
@section('subheading', now()->translatedFormat('l، j F Y'))

@section('content')
    {{-- الشكل الأول: كارت إحصائية. تسمية + رقم + دلتا مقابل الفترة اللي فاتت،
         وسباركلاين ٧ أيام في الركن. أربع كروت مش نسخة من بعضها: واحد بس فيه
         رسم، وواحد فيه لينك. --}}
    <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 sm:gap-4 xl:grid-cols-4">
        @foreach (array_slice($stats, 0, 4) as $stat)
            @php($inner = view('admin.partials.stat', ['stat' => $stat]))
            @if (isset($stat['href']))
                <a href="{{ $stat['href'] }}" class="stat transition hover:border-ink-300 hover:shadow-200">{{ $inner }}</a>
            @else
                <div class="stat">{{ $inner }}</div>
            @endif
        @endforeach
    </div>

    @if (isset($stats[4]))
        <a href="{{ $stats[4]['href'] }}" class="mt-3 flex items-center justify-between gap-3 rounded-lg border border-ink-100 bg-white px-4 py-3 shadow-100 transition hover:border-ink-300">
            <span class="flex items-center gap-2 text-sm text-ink-700">
                <span class="grid h-8 w-8 place-items-center rounded-full bg-brand-50 text-brand-700">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M4 5h16v14H4z"/><path d="M4 7l8 6 8-6"/></svg>
                </span>
                {{ $stats[4]['label'] }}
            </span>
            <span class="flex items-center gap-2 text-sm font-bold text-ink-900">
                {{ $stats[4]['value'] }}
                <span class="text-caption font-medium text-brand-700">{{ __('admin.dashboard.open') }}</span>
            </span>
        </a>
    @endif

    {{-- الشكل الثاني: بلوك الرسم + بلوك الحالة. --}}
    <div class="mt-6 grid gap-4 xl:grid-cols-[1.6fr_1fr]">
        <section class="block flex flex-col p-5 sm:p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="block__title">{{ __('admin.dashboard.sales_14') }}</h2>
                    <p class="block__hint">الأوردرات المدفوعة والمتسلّمة، محوّلة لعملة المتجر.</p>
                </div>
                <a href="{{ route('admin.orders.index') }}" class="chip">كل الأوردرات</a>
            </div>

            <div class="mt-6 flex h-44 items-end gap-1.5 sm:h-52" role="img" aria-label="مبيعات آخر ١٤ يوم">
                @foreach ($salesSeries as $day)
                    <div class="group flex h-full flex-1 flex-col items-center justify-end gap-2">
                        <span class="text-[10px] text-ink-400 opacity-0 transition group-hover:opacity-100">{{ $day['total'] }}</span>
                        <div class="w-full rounded-t-sm {{ $day['percent'] > 0 ? 'bg-brand-500/80 group-hover:bg-brand-600' : 'bg-ink-100' }} transition"
                             style="height: {{ max(4, $day['percent']) }}%"
                             title="{{ $day['label'] }}: {{ $day['total'] }}"></div>
                        <span class="text-[10px] text-ink-400">{{ $day['label'] }}</span>
                    </div>
                @endforeach
            </div>
        </section>

        <section class="block">
            <div class="block__head">
                <div>
                    <h2 class="block__title">الأوردرات حسب الحالة</h2>
                    <p class="block__hint">اضغط أي حالة تشوف أوردراتها.</p>
                </div>
            </div>
            <ul class="divide-y divide-ink-100">
                @foreach ($statusBreakdown as $row)
                    <li>
                        <a href="{{ $row['href'] }}" class="row">
                            <span class="row__id">
                                <span class="row__title">{{ $row['label'] }}</span>
                            </span>
                            <span class="text-sm font-bold tabular-nums text-ink-900">{{ $row['count'] }}</span>
                            @include('partials.status', ['status' => $row['status']])
                        </a>
                    </li>
                @endforeach
            </ul>
        </section>
    </div>

    {{-- الشكل الثالث: صف في جدول، برأس فيه فلتر وبحث. --}}
    <section class="block mt-6">
        <div class="block__head">
            <div>
                <h2 class="block__title">آخر الأوردرات</h2>
                <p class="block__hint">آخر ٥ أوردرات وصلت للمتجر.</p>
            </div>
            <form method="GET" action="{{ route('admin.orders.index') }}" class="flex items-center gap-2">
                <label class="sr-only" for="order-search">بحث برقم الأوردر</label>
                <input id="order-search" name="q" class="input h-9 w-40 py-0 text-xs sm:w-56" placeholder="رقم الأوردر أو العميل">
                <button class="chip">{{ __('pages.layout.search') }}</button>
            </form>
        </div>

        <div class="flex flex-wrap gap-2 border-b border-ink-100 px-5 py-3">
            <a href="{{ route('admin.orders.index') }}" class="chip chip--on">الكل</a>
            @foreach ($statusBreakdown as $row)
                @if ($row['count'] > 0)
                    <a href="{{ $row['href'] }}" class="chip">{{ $row['label'] }} <span class="tabular-nums text-ink-400">{{ $row['count'] }}</span></a>
                @endif
            @endforeach
        </div>

        @forelse ($recentOrders as $order)
            <a href="{{ route('admin.orders.show', $order) }}" class="row border-b border-ink-100 last:border-0">
                <span class="grid h-9 w-9 shrink-0 place-items-center rounded-full bg-ink-50 text-ink-500">
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12v18l-6-4-6 4z"/></svg>
                </span>
                <span class="row__id">
                    <span class="row__title font-mono text-xs">{{ $order->reference }}</span>
                    <span class="row__meta">{{ $order->user?->name }} · {{ $order->created_at->format('d-m-Y H:i') }}</span>
                </span>
                <span class="hidden text-sm font-medium tabular-nums text-ink-700 sm:block"><x-price :minor="$order->total_minor" :currency="$order->currency" :convert="false" /></span>
                @include('partials.status', ['status' => $order->status->value])
            </a>
        @empty
            <div class="empty">
                <span class="empty__icon">
                    <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M6 3h12v18l-6-4-6 4z"/></svg>
                </span>
                <p class="empty__title">مفيش أوردرات لسه</p>
                <p class="empty__body">أول ما حد يشتري، الأوردر بيظهر هنا بكل تفاصيله.</p>
                <a href="{{ route('store.index') }}" class="btn-primary mt-4">{{ __('admin.dashboard.open_store') }}</a>
            </div>
        @endforelse
    </section>

    <div class="mt-6 grid gap-4 xl:grid-cols-2">
        <section class="block">
            <div class="block__head">
                <div>
                    <h2 class="block__title">مخزون قرب يخلص</h2>
                    <p class="block__hint">{{ $lowStockCount > 0 ? $lowStockCount.' منتج بـ٥ أكواد أو أقل' : 'المخزون كله فوق الحد' }}</p>
                </div>
                <a href="{{ route('admin.codes.index') }}" class="chip">{{ __('admin.nav.codes') }}</a>
            </div>
            <ul class="divide-y divide-ink-100">
                @forelse ($lowStock as $product)
                    <li class="row">
                        <span class="row__id">
                            <span class="row__title">{{ $product->name }}</span>
                            {{-- Half the catalogue already names its platform
                                 ("شحن 60 UC — PUBG Mobile"), so printing it
                                 again read as a duplicated name. --}}
                            @if (! str_contains($product->name, $product->platform))
                                <span class="row__meta">{{ $product->platform }}</span>
                            @endif
                        </span>
                        <span class="text-sm font-bold tabular-nums {{ $product->available_codes_count == 0 ? 'text-ink-400' : ($product->available_codes_count <= 2 ? 'text-danger-600' : 'text-warning-600') }}">
                            {{ $product->available_codes_count }}
                        </span>
                    </li>
                @empty
                    <li class="empty">
                        <span class="empty__icon">
                            <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"><path d="M20 6L9 17l-5-5"/></svg>
                        </span>
                        <p class="empty__title">المخزون كله تمام</p>
                        <p class="empty__body">مفيش منتج قرب يخلص دلوقتي.</p>
                    </li>
                @endforelse
            </ul>
        </section>

        @if (! empty($topProducts))
            <section class="block">
                <div class="block__head">
                    <div>
                        <h2 class="block__title">الأكثر مبيعاً</h2>
                        <p class="block__hint">آخر ٣٠ يوم.</p>
                    </div>
                </div>
                <ul class="space-y-3 p-5">
                    @foreach ($topProducts as $product)
                        <li>
                            <div class="flex items-center justify-between gap-3 text-xs">
                                <span class="truncate text-ink-800">{{ $product['name'] }}</span>
                                <span class="shrink-0 font-medium tabular-nums text-ink-500">{{ $product['qty'] }} قطعة</span>
                            </div>
                            <div class="mt-1.5 h-1.5 w-full overflow-hidden rounded-full bg-ink-100">
                                <div class="h-full rounded-full bg-brand-500" style="width: {{ $product['percent'] }}%"></div>
                            </div>
                        </li>
                    @endforeach
                </ul>
            </section>
        @endif
    </div>
@endsection
