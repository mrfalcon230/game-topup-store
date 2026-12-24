@extends('layouts.store')

@section('title', 'حسابي')

@section('content')
    <div class="grid gap-6 lg:grid-cols-[1fr_1.7fr]">
        <aside class="card h-fit p-6">
            <div class="flex items-center gap-3">
                <span class="grid h-12 w-12 place-items-center rounded-full bg-brand-50 text-lg font-bold text-brand-700">
                    {{ mb_substr($user->name, 0, 1) }}
                </span>
                <div>
                    <p class="font-bold">{{ $user->name }}</p>
                    <p class="text-xs text-ink-500">{{ $user->email }}</p>
                </div>
            </div>
            <dl class="mt-5 space-y-2 border-t border-ink-100 pt-4 text-sm">
                <div class="flex justify-between"><dt class="text-ink-500">عضو من</dt><dd>{{ $user->created_at->format('Y-m-d') }}</dd></div>
                <div class="flex justify-between"><dt class="text-ink-500">عدد الأوردرات</dt><dd>{{ $orders->total() }}</dd></div>
                <div class="flex justify-between"><dt class="text-ink-500">نوع الحساب</dt><dd>{{ $user->isAdmin() ? 'إدارة' : 'عميل' }}</dd></div>
            </dl>

            <div class="mt-5 rounded-xl bg-ink-50 p-4">
                <p class="text-xs text-ink-500">رصيد المحفظة</p>
                <p class="mt-1 text-xl font-bold"><x-price :minor="$balance->minor" :currency="$balance->currency" :convert="false" /></p>
                <a href="{{ route('account.wallet') }}" class="btn-ghost mt-3 w-full text-xs">كل حركة الرصيد</a>
            </div>

            @if ($transactions->isNotEmpty())
                <ul class="mt-4 space-y-2 border-t border-ink-100 pt-4 text-xs">
                    @foreach ($transactions as $transaction)
                        <li class="flex items-center justify-between gap-2">
                            <span class="text-ink-500">{{ $transaction->created_at->format('m-d') }}</span>
                            <span class="{{ $transaction->amount_minor < 0 ? 'text-rose-600' : 'text-emerald-600' }} font-medium">
                                {{ $transaction->amount_minor < 0 ? '−' : '+' }}<x-price :minor="abs($transaction->amount_minor)" :currency="$transaction->currency" :convert="false" />
                            </span>
                        </li>
                    @endforeach
                </ul>
            @endif
            @if ($user->isAdmin())
                <a href="{{ route('admin.dashboard') }}" class="btn-ghost mt-4 w-full">لوحة التحكم</a>
            @endif
        </aside>

        <section class="card overflow-hidden">
            <h2 class="border-b border-ink-100 px-5 py-4 text-sm font-bold">أوردراتي</h2>
            @forelse ($orders as $order)
                <a href="{{ route('orders.show', $order) }}" class="flex items-center justify-between gap-4 border-b border-ink-100 px-5 py-4 last:border-0 hover:bg-ink-50/60">
                    <div>
                        <p class="font-mono text-xs font-medium">{{ $order->reference }}</p>
                        <p class="mt-1 text-xs text-ink-500">{{ $order->items->sum('quantity') }} منتج · {{ $order->created_at->format('Y-m-d H:i') }}</p>
                    </div>
                    <div class="flex items-center gap-4">
                        <span class="text-sm font-medium"><x-price :minor="$order->total_minor" :currency="$order->currency" :convert="false" /></span>
                        @include('partials.status', ['status' => $order->status->value])
                    </div>
                </a>
            @empty
                <div class="px-5 py-12 text-center text-sm text-ink-500">
                    مفيش أوردرات لسه.
                    <a href="{{ route('store.index') }}" class="text-brand-600 hover:underline">ابدأ من المتجر</a>
                </div>
            @endforelse
        </section>
    </div>

    <div class="mt-4">{{ $orders->links() }}</div>
@endsection
