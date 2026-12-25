@extends('layouts.store')

@section('title', 'حسابي')

@section('content')
    <div class="tu-wrap pb-14">
        <div class="flex flex-wrap items-end justify-between gap-3">
            <div>
                <h1 class="text-2xl font-bold">أهلاً، {{ $user->name }}</h1>
                <p class="mt-1 text-sm text-ink-500">كل أوردراتك وأكوادك في مكان واحد.</p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <a href="{{ route('store.index') }}" class="btn-primary">اشحن بطاقة جديدة</a>
                <form method="POST" action="{{ route('logout') }}">
                    @csrf
                    <button class="btn-ghost">تسجيل الخروج</button>
                </form>
            </div>
        </div>

        @if (session('status'))
            <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
        @endif

        {{-- The three numbers a buyer actually opens this page for. --}}
        <div class="mt-6 grid grid-cols-2 gap-3 sm:grid-cols-3">
            <div class="card p-4">
                <p class="text-xs text-ink-500">عدد الأوردرات</p>
                <p class="mt-1 text-2xl font-bold tabular-nums">{{ $orders->total() }}</p>
            </div>
            <div class="card p-4">
                <p class="text-xs text-ink-500">إجمالي المصروف</p>
                <p class="mt-1 text-2xl font-bold"><x-price :minor="$spent->minor" :currency="$spent->currency" :convert="false" /></p>
            </div>
            <div class="card col-span-2 p-4 sm:col-span-1">
                <p class="text-xs text-ink-500">آخر أوردر</p>
                @if ($lastOrder)
                    <p class="mt-1 font-mono text-sm font-bold">{{ $lastOrder->reference }}</p>
                    <p class="mt-1 flex items-center gap-2 text-xs text-ink-500">
                        {{ $lastOrder->created_at->format('d-m-Y') }}
                        @include('partials.status', ['status' => $lastOrder->status->value])
                    </p>
                @else
                    <p class="mt-2 text-sm text-ink-500">لسه مفيش</p>
                @endif
            </div>
        </div>

        <div class="mt-6 grid gap-6 lg:grid-cols-[1.6fr_1fr]">
            <section class="card overflow-hidden" id="orders">
                <div class="flex items-center justify-between border-b border-ink-100 px-5 py-4">
                    <h2 class="text-sm font-bold">أوردراتي</h2>
                    @if ($orders->total() > 0)
                        <span class="text-xs text-ink-500">{{ $orders->total() }} أوردر</span>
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
                    <article class="border-b border-ink-100 px-5 py-4 last:border-0">
                        <div class="flex flex-wrap items-start justify-between gap-3">
                            <div class="min-w-0">
                                <p class="font-mono text-xs font-medium">{{ $order->reference }}</p>
                                <p class="mt-1 text-xs text-ink-500">
                                    {{ $order->created_at->format('d-m-Y H:i') }} · {{ $order->items->sum('quantity') }} منتج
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
                                    <li class="flex items-center justify-between gap-3 rounded-xl border border-ink-100 bg-ink-50/60 px-3 py-2">
                                        <div class="min-w-0">
                                            <p class="text-[11px] text-ink-500">{{ $row['name'] }}</p>
                                            <code class="block truncate font-mono text-sm tracking-wider text-ink-900">{{ $row['code'] }}</code>
                                        </div>
                                        <button type="button"
                                                class="btn-ghost shrink-0 px-2.5 py-1 text-[11px]"
                                                data-copy="{{ $row['code'] }}"
                                                data-copied="اتنسخ ✓">نسخ</button>
                                    </li>
                                @endforeach
                            </ul>
                        @elseif ($order->status->value === 'pending')
                            <p class="mt-3 rounded-xl bg-amber-50 px-3 py-2 text-xs text-amber-800">
                                لسه مستني الدفع. لو دفعت بالفعل، الأوردر هيتفعّل تلقائي خلال دقايق.
                            </p>
                        @endif

                        <div class="mt-3 flex flex-wrap items-center gap-3 text-xs">
                            <a href="{{ route('orders.show', $order) }}" class="font-medium text-brand-600 hover:underline">تفاصيل الأوردر ←</a>
                            @if ($delivered->isNotEmpty())
                                <span class="text-ink-400">الأكواد متاحة هنا في أي وقت</span>
                            @endif
                        </div>
                    </article>
                @empty
                    <div class="px-6 py-10 text-center">
                        <span class="mx-auto grid h-14 w-14 place-items-center rounded-2xl bg-brand-50 text-brand-700">
                            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"><path d="M4 7h16v13H4z"/><path d="M8.5 7V5.5a3.5 3.5 0 0 1 7 0V7"/></svg>
                        </span>
                        <h3 class="mt-4 text-lg font-bold">لسه مفيش أوردرات</h3>
                        <p class="mx-auto mt-2 max-w-md text-sm text-ink-500">
                            اختار البطاقة اللي محتاجها، ادفع، والكود يوصلك هنا في نفس اللحظة.
                        </p>
                        <ol class="mx-auto mt-5 grid max-w-lg gap-2 text-start text-xs text-ink-600 sm:grid-cols-3">
                            <li class="rounded-xl border border-ink-100 p-3"><b class="block text-ink-900">١. اختار البطاقة</b>حسب المنصة والفئة.</li>
                            <li class="rounded-xl border border-ink-100 p-3"><b class="block text-ink-900">٢. ادفع</b>بالطريقة اللي تريحك.</li>
                            <li class="rounded-xl border border-ink-100 p-3"><b class="block text-ink-900">٣. استلم الكود</b>وهو محفوظ هنا.</li>
                        </ol>
                        <a href="{{ route('store.index') }}" class="btn-primary mt-5 inline-flex">ابدأ من المتجر</a>
                    </div>
                @endforelse
            </section>

            <aside class="flex flex-col gap-6">
                <section class="card p-5">
                    <div class="flex items-center gap-3">
                        <span class="grid h-11 w-11 place-items-center rounded-full bg-brand-50 text-base font-bold text-brand-700">
                            {{ mb_substr($user->name, 0, 1) }}
                        </span>
                        <div class="min-w-0">
                            <p class="truncate font-bold">{{ $user->name }}</p>
                            <p class="truncate text-xs text-ink-500">{{ $user->email }}</p>
                        </div>
                    </div>
                    <dl class="mt-4 space-y-2 border-t border-ink-100 pt-4 text-sm">
                        <div class="flex justify-between"><dt class="text-ink-500">عضو من</dt><dd>{{ $user->created_at->format('Y-m-d') }}</dd></div>
                        <div class="flex justify-between"><dt class="text-ink-500">نوع الحساب</dt><dd>{{ $user->isAdmin() ? 'إدارة' : 'عميل' }}</dd></div>
                    </dl>

                    <form method="POST" action="{{ route('account.password') }}" class="mt-4 border-t border-ink-100 pt-4">
                        @csrf
                        <h3 class="text-sm font-bold">تغيير الباسورد</h3>
                        <div class="mt-3 space-y-2">
                            <label class="sr-only" for="current_password">الباسورد الحالي</label>
                            <input class="input" id="current_password" type="password" name="current_password"
                                   placeholder="الباسورد الحالي" required autocomplete="current-password">
                            @error('current_password')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror

                            <label class="sr-only" for="password">الباسورد الجديد</label>
                            <input class="input" id="password" type="password" name="password"
                                   placeholder="الباسورد الجديد (٨ حروف على الأقل)" required autocomplete="new-password">
                            @error('password')<p class="text-xs text-rose-600">{{ $message }}</p>@enderror

                            <label class="sr-only" for="password_confirmation">تأكيد الباسورد</label>
                            <input class="input" id="password_confirmation" type="password" name="password_confirmation"
                                   placeholder="تأكيد الباسورد الجديد" required autocomplete="new-password">
                        </div>
                        <button class="btn-ghost mt-3 w-full text-xs">تغيير الباسورد</button>
                    </form>
                </section>

                <section class="card p-5">
                    <p class="text-xs text-ink-500">رصيد المحفظة</p>
                    <p class="mt-1 text-xl font-bold"><x-price :minor="$balance->minor" :currency="$balance->currency" :convert="false" /></p>
                    <a href="{{ route('account.wallet') }}" class="btn-ghost mt-3 w-full text-xs">كل حركة الرصيد</a>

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
                        <a href="{{ route('admin.dashboard') }}" class="btn-ghost mt-4 w-full text-xs">لوحة التحكم</a>
                    @endif
                </section>
            </aside>
        </div>

        @if ($orders->hasPages())
            <div class="mt-4">{{ $orders->links() }}</div>
        @endif
    </div>
@endsection
