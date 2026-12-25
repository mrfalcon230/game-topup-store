@extends('layouts.store')

@section('title', __('pages.account.title'))

@section('content')
    <div class="tu-wrap pb-14">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">{{ __('pages.account.welcome', ['name' => $user->name]) }}</h1>
                <p class="mt-1 text-sm s-mid">{{ __('pages.account.lead') }}</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('store.index') }}" class="btn-primary">{{ __('pages.account.new_card') }}</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn-ghost">{{ __('pages.account.sign_out') }}</button>
                </form>
            </div>
        </div>

        @if (session('status'))
            <p class="mt-4 rounded-xl border s-ok-line s-ok-soft px-4 py-3 text-sm s-ok">{{ session('status') }}</p>
        @endif

        {{-- The three numbers a buyer actually opens this page for. --}}
        <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3">
            <div class="card p-4">
                <p class="text-xs s-mid">{{ __('pages.account.orders_count') }}</p>
                <p class="mt-1 text-2xl font-bold tabular-nums">{{ $orders->total() }}</p>
            </div>
            <div class="card p-4">
                <p class="text-xs s-mid">{{ __('pages.account.total_spent') }}</p>
                <p class="mt-1 text-2xl font-bold"><x-price :minor="$spent->minor" :currency="$spent->currency" :convert="false" /></p>
            </div>
            <div class="card col-span-2 p-4 sm:col-span-1">
                <p class="text-xs s-mid">{{ __('pages.account.last_order') }}</p>
                @if ($lastOrder)
                    <p class="mt-1 font-mono text-sm font-bold">{{ $lastOrder->reference }}</p>
                    <p class="mt-1 flex items-center gap-2 text-xs s-mid">
                        {{ $lastOrder->created_at->format('d-m-Y') }}
                        @include('partials.status', ['status' => $lastOrder->status->value])
                    </p>
                @else
                    <p class="mt-2 text-sm s-mid">{{ __('pages.account.none_yet') }}</p>
                @endif
            </div>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-[1.6fr_1fr]">
            <section class="card overflow-hidden" id="orders">
                <div class="flex items-center justify-between border-b s-line px-5 py-4">
                    <h2 class="text-sm font-bold">{{ __('pages.account.my_orders') }}</h2>
                    @if ($orders->total() > 0)
                        <span class="text-xs s-mid">{{ __('pages.account.orders_total', ['count' => $orders->total()]) }}</span>
                    @endif
                </div>

                @forelse ($orders as $order)
                    @php
                        // The code is the product. It belongs on this page, not one
                        // click away: a buyer re-opens the account page to copy it.
                        // Only a code that was actually sold is shown. A
                        // reserved code belongs to a pending order, and a
                        // cancelled order's code is back in stock: showing
                        // either would hand a buyer a code nobody paid for.
                        $delivered = $order->items->flatMap(fn ($item) => $item->codes
                            ->where('status', \App\Enums\ProductCodeStatus::Sold)
                            ->map(fn ($code) => [
                                'code' => $code->code,
                                'name' => $item->product_name,
                            ]));
                    @endphp
                    <article class="border-b s-line px-5 py-4 last:border-0">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-mono text-xs font-medium">{{ $order->reference }}</p>
                                <p class="mt-1 text-xs s-mid">
                                    {{ $order->created_at->format('d-m-Y H:i') }} · {{ __('pages.account.items_count', ['count' => $order->items->sum('quantity')]) }}
                                </p>
                            </div>
                            <div class="flex items-center gap-3">
                                <span class="text-sm font-bold"><x-price :minor="$order->total_minor" :currency="$order->currency" :convert="false" /></span>
                                @include('partials.status', ['status' => $order->status->value])
                            </div>
                        </div>

                        @if ($delivered->isNotEmpty())
                            <ul class="mt-3 space-y-2">
                                @foreach ($delivered as $row)
                                    <li class="flex items-center justify-between gap-3 rounded-xl border s-line s-panel px-3 py-2">
                                        <div class="min-w-0">
                                            <p class="text-[11px] s-mid">{{ $row['name'] }}</p>
                                            <code class="block truncate font-mono text-sm tracking-wider s-fg">{{ $row['code'] }}</code>
                                        </div>
                                        <button type="button"
                                                class="btn-ghost shrink-0 px-2.5 py-1 text-[11px]"
                                                data-copy="{{ $row['code'] }}"
                                                data-copied="{{ __('pages.account.copied') }}">{{ __('pages.account.copy') }}</button>
                                    </li>
                                @endforeach
                            </ul>
                        @elseif ($order->status->value === 'pending')
                            <p class="mt-3 rounded-xl s-warn-soft px-3 py-2 text-xs s-warn">
                                {{ __('pages.account.awaiting_payment') }}
                            </p>
                        @endif

                        <div class="mt-3 flex flex-wrap items-center gap-3 text-xs">
                            <a href="{{ route('orders.show', $order) }}" class="font-medium s-brand-fg hover:underline">{{ __('pages.account.order_details') }}</a>
                            @if ($delivered->isNotEmpty())
                                <span class="s-low">{{ __('pages.account.codes_here') }}</span>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="px-6 py-10 text-center">
                        <span class="mx-auto grid h-14 w-14 place-items-center rounded-2xl s-brand-soft s-brand-fg">
                            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16v13H4z"/><path d="M8.5 7V5.5a3.5 3.5 0 0 1 7 0V7"/></svg>
                        </span>
                        <h3 class="mt-4 text-lg font-bold">{{ __('pages.account.empty_title') }}</h3>
                        <p class="mx-auto mt-2 max-w-md text-sm s-mid">
                            {{ __('pages.account.empty_body') }}
                        </p>
                        <ol class="mx-auto mt-5 grid max-w-lg gap-2 text-start text-xs s-mid sm:grid-cols-3">
                            <li class="rounded-xl border s-line p-3"><b class="block s-fg">{{ __('pages.account.step_choose') }}</b>{{ __('pages.account.step_choose_body') }}</li>
                            <li class="rounded-xl border s-line p-3"><b class="block s-fg">{{ __('pages.account.step_pay') }}</b>بالطريقة اللي تريحك.</li>
                            <li class="rounded-xl border s-line p-3"><b class="block s-fg">{{ __('pages.account.step_receive') }}</b>وهو محفوظ هنا.</li>
                        </ol>
                        <a href="{{ route('store.index') }}" class="btn-primary mt-5 inline-flex">{{ __('pages.account.start_store') }}</a>
                    </div>
                @endforelse
            </section>

            <aside class="flex flex-col gap-6">
                <section class="card p-5">
                    <div class="flex items-center gap-3">
                        <span class="grid h-11 w-11 place-items-center rounded-full s-brand-soft text-base font-bold s-brand-fg">
                            {{ mb_substr($user->name, 0, 1) }}
                        </span>
                        <div class="min-w-0">
                            <p class="truncate font-bold">{{ $user->name }}</p>
                            <p class="truncate text-xs s-mid">{{ $user->email }}</p>
                        </div>
                    </div>
                    <dl class="mt-4 space-y-2 border-t s-line pt-4 text-sm">
                        <div class="flex justify-between"><dt class="s-mid">{{ __('pages.account.member_since') }}</dt><dd>{{ $user->created_at->translatedFormat('j F Y') }}</dd></div>
                        <div class="flex justify-between"><dt class="s-mid">{{ __('pages.account.account_type') }}</dt><dd>{{ $user->isAdmin() ? 'إدارة' : 'عميل' }}</dd></div>
                    </dl>

                    <form method="POST" action="{{ route('account.password') }}" class="mt-4 border-t s-line pt-4">
                        @csrf
                        <h3 class="text-sm font-bold">{{ __('pages.account.change_password') }}</h3>
                        <div class="mt-3 space-y-2">
                            <label class="sr-only" for="current_password">{{ __('pages.account.current_password') }}</label>
                            <input class="input" id="current_password" type="password" name="current_password"
                                   placeholder="{{ __('pages.account.current_password') }}" required autocomplete="current-password">
                            @error('current_password')<p class="text-xs s-off">{{ $message }}</p>@enderror

                            <label class="sr-only" for="password">{{ __('pages.account.new_password') }}</label>
                            <input class="input" id="password" type="password" name="password"
                                   placeholder="{{ __('pages.account.new_password_hint') }}" required autocomplete="new-password">
                            @error('password')<p class="text-xs s-off">{{ $message }}</p>@enderror

                            <label class="sr-only" for="password_confirmation">{{ __('pages.account.confirm_password') }}</label>
                            <input class="input" id="password_confirmation" type="password" name="password_confirmation"
                                   placeholder="{{ __('pages.account.confirm_password_hint') }}" required autocomplete="new-password">
                        </div>
                        <button class="btn-ghost mt-3 w-full text-xs">{{ __('pages.account.change_password') }}</button>
                    </form>
                </section>

                <section class="card p-5">
                    <p class="text-xs s-mid">{{ __('pages.checkout.wallet') }}</p>
                    <p class="mt-1 text-xl font-bold"><x-price :minor="$balance->minor" :currency="$balance->currency" :convert="false" /></p>
                    <a href="{{ route('account.wallet') }}" class="btn-ghost mt-3 w-full text-xs">{{ __('pages.account.wallet_history') }}</a>

                    @if ($transactions->isNotEmpty())
                        <ul class="mt-4 space-y-2 border-t s-line pt-4 text-xs">
                            @foreach ($transactions as $transaction)
                                <li class="flex items-center justify-between gap-2">
                                    <span class="s-mid">{{ $transaction->created_at->format('m-d') }}</span>
                                    <span class="{{ $transaction->amount_minor < 0 ? 's-off' : 's-ok' }} font-medium">
                                        {{ $transaction->amount_minor < 0 ? '−' : '+' }}<x-price :minor="abs($transaction->amount_minor)" :currency="$transaction->currency" :convert="false" />
                                    </span>
                                </li>
                            @endforeach
                        </ul>
                    @endif

                    @if ($user->isAdmin())
                        <a href="{{ route('admin.dashboard') }}" class="btn-ghost mt-4 w-full text-xs">{{ __('pages.account.admin_panel') }}</a>
                    @endif
                </section>
            </aside>
        </div>

        @if ($orders->hasPages())
            <div class="mt-4">{{ $orders->links() }}</div>
        @endif
    </div>
@endsection
