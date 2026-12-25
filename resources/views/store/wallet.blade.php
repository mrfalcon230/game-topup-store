@extends('layouts.store')

@section('title', 'محفظتي')

@section('content')
    <div class="flex flex-wrap items-end justify-between gap-3">
        <div>
            <h1 class="text-2xl font-bold">محفظتي</h1>
            <p class="mt-1 text-sm text-ink-500">رصيدك في المتجر، وتقدر تدفع منه في الشيك أوت.</p>
        </div>
        <a href="{{ route('account.show') }}" class="btn-ghost">رجوع للحساب</a>
    </div>

    <section class="card mt-6 p-6">
        <p class="text-xs text-ink-500">الرصيد الحالي</p>
        <p class="mt-1 text-3xl font-bold"><x-price :minor="$balance->minor" :currency="$balance->currency" :convert="false" /></p>
    </section>

    <section class="card mt-4 overflow-hidden">
        <h2 class="border-b border-ink-100 px-5 py-4 text-sm font-bold">حركة الرصيد</h2>
        @forelse ($transactions as $transaction)
            <div class="flex items-center justify-between gap-4 border-b border-ink-100 px-5 py-4 last:border-0">
                <div>
                    <p class="text-sm font-medium">
                        @switch($transaction->type)
                            @case('deposit') إيداع @break
                            @case('purchase') دفع أوردر @break
                            @case('refund') استرداد @break
                            @default تعديل من الإدارة
                        @endswitch
                    </p>
                    <p class="mt-1 text-xs text-ink-500">
                        {{ $transaction->created_at->format('Y-m-d H:i') }}
                        @if ($transaction->note) · {{ $transaction->note }} @endif
                        @if ($transaction->order_id) · أوردر #{{ $transaction->order_id }} @endif
                    </p>
                </div>
                <div class="text-end">
                    <p class="text-sm font-semibold {{ $transaction->amount_minor < 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                        {{ $transaction->amount_minor < 0 ? '−' : '+' }}<x-price :minor="abs($transaction->amount_minor)" :currency="$transaction->currency" :convert="false" />
                    </p>
                    <p class="mt-1 text-xs text-ink-500">الرصيد بعدها <x-price :minor="$transaction->balance_after_minor" :currency="$transaction->currency" :convert="false" /></p>
                </div>
            </div>
        @empty
            <div class="px-5 py-12 text-center text-sm text-ink-500">مفيش حركة على الرصيد لسه.</div>
        @endforelse
    </section>

    <div class="mt-4">{{ $transactions->links() }}</div>
@endsection
