@extends('layouts.admin')

@section('title', 'المحافظ')
@section('heading', 'محافظ العملاء')
@section('subheading', 'أضف رصيد أو اخصم برصيد بسبب مكتوب — كل حركة بتتسجل في كشف العميل')

@section('content')
    <div class="space-y-4">
        <section class="card px-5 py-4 overflow-x-auto">
            <form method="GET" action="{{ route('admin.wallets.index') }}" class="flex flex-wrap items-end gap-3">
                <div class="flex-1">
                    <label class="text-xs text-ink-500" for="wallet-search">دور على عميل بالاسم أو الإيميل</label>
                    <input id="wallet-search" name="q" value="{{ $search }}" class="input mt-1 w-full" placeholder="مثال: mahmoud@example.com">
                </div>
                <button class="btn-ghost">بحث</button>
            </form>
        </section>

        <section class="card overflow-hidden">
            <table class="w-full text-sm">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-4 py-3 text-start font-medium">العميل</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.wallets.col_balance') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.wallets.col_adjust') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr class="border-t border-ink-100 align-middle">
                            <td class="px-4 py-3">
                                <p class="font-medium">{{ $user->name }}</p>
                                <p class="text-xs text-ink-500">{{ $user->email }}</p>
                            </td>
                            <td class="px-4 py-3 font-mono text-xs">
                                <x-price :minor="$user->wallet?->balance_minor ?? 0" :currency="$user->wallet?->currency ?? $base" :convert="false" />
                            </td>
                            <td class="px-4 py-3">
                                <form method="POST" action="{{ route('admin.wallets.adjust', $user) }}" class="flex flex-wrap items-center gap-2">
                                    @csrf
                                    <select name="direction" class="input w-24 text-xs">
                                        <option value="add">{{ __('admin.wallets.add') }}</option>
                                        <option value="subtract">{{ __('admin.wallets.subtract') }}</option>
                                    </select>
                                    <input name="amount" class="input w-24 font-mono text-xs" placeholder="0.00" inputmode="decimal">
                                    <input name="reason" class="input flex-1 text-xs" placeholder="السبب (إجباري)">
                                    <button class="btn-ghost px-3 text-xs">{{ __('admin.wallets.apply') }}</button>
                                </form>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <div>{{ $users->links() }}</div>

        <section class="card overflow-hidden">
            <h2 class="border-b border-ink-100 px-5 py-4 text-sm font-bold">{{ __('admin.wallets.recent') }}</h2>
            <table class="w-full text-sm">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-4 py-3 text-start font-medium">العميل</th>
                        <th class="px-4 py-3 text-start font-medium">النوع</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('validation.attributes.amount') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.wallets.col_reason') }}</th>
                        <th class="px-4 py-3 text-start font-medium">الوقت</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($transactions as $transaction)
                        <tr class="border-t border-ink-100">
                            <td class="px-4 py-3 text-xs">{{ $transaction->wallet?->user?->email ?? '—' }}</td>
                            <td class="px-4 py-3 text-xs">
                                @switch($transaction->type)
                                    @case('deposit') {{ __('pages.wallet.deposit') }} @break
                                    @case('purchase') دفع أوردر @break
                                    @case('refund') {{ __('pages.wallet.refund') }} @break
                                    @default تعديل
                                @endswitch
                            </td>
                            <td class="px-4 py-3 font-mono text-xs {{ $transaction->amount_minor < 0 ? 'text-rose-600' : 'text-emerald-600' }}">
                                {{ $transaction->amount_minor < 0 ? '−' : '+' }}<x-price :minor="abs($transaction->amount_minor)" :currency="$transaction->currency" :convert="false" />
                            </td>
                            <td class="px-4 py-3 text-xs text-ink-500">{{ $transaction->note ?? '—' }}</td>
                            <td class="px-4 py-3 text-xs text-ink-500">{{ $transaction->created_at->format('Y-m-d H:i') }}</td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="px-4 py-8 text-center text-xs text-ink-500">مفيش حركات لسه.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </section>
    </div>
@endsection
