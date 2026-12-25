@extends('layouts.admin')

@section('title', 'الأوردرات')
@section('heading', 'الأوردرات')
@section('subheading', 'كل الطلبات وحالتها')

@section('content')
    <section class="block overflow-x-auto">
        <div class="block__head">
            <div>
                <h2 class="block__title">كل الأوردرات</h2>
                <p class="block__hint">{{ $orders->total() }} أوردر{{ $status !== '' ? ' بحالة محددة' : '' }}</p>
            </div>
            <form method="GET" action="{{ route('admin.orders.index') }}" class="flex items-center gap-2">
                @if ($status !== '')
                    <input type="hidden" name="status" value="{{ $status }}">
                @endif
                <label class="sr-only" for="q">بحث</label>
                <input id="q" name="q" value="{{ $search }}" class="input h-9 w-44 py-0 text-xs sm:w-64" placeholder="رقم الأوردر أو العميل">
                <button class="chip">بحث</button>
            </form>
        </div>

        <div class="flex flex-wrap gap-2 border-b border-ink-100 px-5 py-3">
            <a href="{{ route('admin.orders.index') }}" class="chip {{ $status === '' ? 'chip--on' : '' }}">الكل <span class="tabular-nums text-ink-400">{{ $counts->sum() }}</span></a>
            @foreach (['pending' => 'بانتظار الدفع', 'paid' => 'مدفوع', 'fulfilled' => 'اتسلّم', 'cancelled' => 'ملغي', 'refunded' => 'مرتجع'] as $key => $label)
                @if (($counts[$key] ?? 0) > 0)
                    <a href="{{ route('admin.orders.index', ['status' => $key]) }}" class="chip {{ $status === $key ? 'chip--on' : '' }}">{{ $label }} <span class="tabular-nums text-ink-400">{{ $counts[$key] }}</span></a>
                @endif
            @endforeach
        </div>

        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-caption text-ink-500">
                <tr>
                    <th class="px-5 py-3 text-start font-medium">{{ __('pages.checkout.order_summary') }}</th>
                    <th class="px-3 py-3 text-start font-medium">العميل</th>
                    <th class="px-3 py-3 text-start font-medium">الحالة</th>
                    <th class="px-3 py-3 text-start font-medium">{{ __('shop.cart.total') }}</th>
                    <th class="px-5 py-3 text-start font-medium">{{ __('admin.orders.col_date') }}</th>
                </tr>
            </thead>
            <tbody>
                @forelse ($orders as $order)
                    <tr class="border-t border-ink-100 hover:bg-ink-50/60">
                        <td class="px-5 py-3.5">
                            <a href="{{ route('admin.orders.show', $order) }}" class="font-mono text-xs font-medium hover:text-brand-600">{{ $order->reference }}</a>
                        </td>
                        <td class="px-3 py-3.5">{{ $order->user->name }}</td>
                        <td class="px-3 py-3.5">@include('partials.status', ['status' => $order->status->value])</td>
                        <td class="px-3 py-3.5"><x-price :minor="$order->total_minor" :currency="$order->currency" :convert="false" /></td>
                        <td class="px-5 py-3.5 text-xs text-ink-500">{{ $order->created_at->format('d-m-Y H:i') }}</td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5">
                            @include('admin.partials.empty', [
                                'icon' => 'receipt',
                                'title' => 'مفيش أوردرات لسه',
                                'body' => 'أول ما حد يشتري، الطلب هيظهر هنا بحالته وإجماليه.',
                            ])
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </section>

    <div class="mt-4 flex flex-wrap items-center justify-between gap-3">
        <p class="text-xs text-ink-500">
            {{ __('admin.roles.actions.view') }} {{ $orders->firstItem() ?? 0 }}–{{ $orders->lastItem() ?? 0 }} من {{ $orders->total() }} أوردر
        </p>
        {{ $orders->links() }}
    </div>
@endsection
