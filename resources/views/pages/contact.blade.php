@extends('layouts.store')

@section('title', __('pages.contact.title'))

@section('content')
    <div class="mx-auto max-w-4xl">
        <h1 class="text-2xl font-bold text-ink-900">{{ __('pages.contact.title') }}</h1>
        <p class="mt-3 max-w-2xl text-base leading-8 text-ink-700">
            {{ __('pages.contact.lead') }}
        </p>

        @if (session('status'))
            <div class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        <div class="mt-8 grid gap-6 md:grid-cols-[1.4fr_1fr]">
            <form method="POST" action="{{ route('pages.contact.store') }}" class="card p-6">
                @csrf

                {{-- A person never fills this one; a bot fills every field it finds. --}}
                <div class="hidden" aria-hidden="true">
                    <label for="website">{{ __('pages.contact.honeypot_label') }}</label>
                    <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="name">{{ __('pages.contact.name') }}</label>
                        <input class="input" id="name" name="name" value="{{ old('name', auth()->user()?->name) }}" required>
                        @error('name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="email">{{ __('pages.contact.email') }}</label>
                        <input class="input" id="email" name="email" type="email" dir="ltr" value="{{ old('email', auth()->user()?->email) }}" required>
                        @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="mt-4">
                    <label class="label" for="order_reference">{{ __('pages.contact.order_reference') }} <span class="text-ink-500">{{ __('pages.contact.order_reference_hint') }}</span></label>
                    <input class="input" id="order_reference" name="order_reference" dir="ltr" placeholder="ORD-XXXXXXXX" value="{{ old('order_reference') }}">
                    @error('order_reference')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>

                <div class="mt-4">
                    <label class="label" for="message">{{ __('pages.contact.message') }}</label>
                    <textarea class="input min-h-40" id="message" name="message" required>{{ old('message') }}</textarea>
                    @error('message')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>

                <button class="btn-primary mt-6">{{ __('pages.contact.submit') }}</button>
            </form>

            <aside class="space-y-4">
                <section class="card p-5">
                    <h2 class="text-base font-bold text-ink-900">{{ __('pages.contact.hours_title') }}</h2>
                    <p class="mt-2 text-sm leading-7 text-ink-700">{{ __('pages.contact.hours_body') }}</p>
                </section>
                <section class="card p-5">
                    <h2 class="text-base font-bold text-ink-900">{{ __('pages.contact.before_title') }}</h2>
                    <p class="mt-2 text-sm leading-7 text-ink-700">{{ __('pages.contact.before_body') }}</p>
                </section>
                <section class="card p-5">
                    <h2 class="text-base font-bold text-ink-900">{{ __('pages.contact.more_title') }}</h2>
                    <div class="mt-3 flex flex-wrap gap-2 text-sm">
                        <a href="{{ route('pages.faq') }}" class="btn-ghost">{{ __('pages.static.links.faq') }}</a>
                        <a href="{{ route('pages.refunds') }}" class="btn-ghost">{{ __('pages.static.links.refunds') }}</a>
                        <a href="{{ route('pages.terms') }}" class="btn-ghost">{{ __('pages.static.links.terms') }}</a>
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection
