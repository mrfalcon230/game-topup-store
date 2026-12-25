@extends('layouts.store')

@section('title', __('pages.auth.login_title'))

@section('content')
    <div class="mx-auto max-w-md">
        <div class="card p-7">
            <h1 class="text-xl font-bold">{{ __('pages.auth.login_heading') }}</h1>
            <p class="mt-1 text-sm text-ink-500">{{ __('pages.auth.login_lead') }}</p>

            <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="label" for="email">{{ __('pages.auth.email') }}</label>
                    <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
                    @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password">{{ __('pages.auth.password') }}</label>
                    <input class="input" id="password" type="password" name="password" required>
                    @error('password')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    <a href="{{ route('password.request') }}" class="mt-2 inline-block text-xs text-brand-600 hover:underline">{{ __('pages.auth.forgot_link') }}</a>
                </div>
                <button class="btn-primary w-full">{{ __('pages.auth.login_submit') }}</button>
            </form>

            @include('store.partials.social')

            @if (session('status'))
                <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
            @endif

            <p class="mt-4 text-center text-xs text-ink-500">
                {{ __('pages.auth.no_account') }} <a href="{{ route('register') }}" class="text-brand-600 hover:underline">{{ __('pages.auth.sign_up') }}</a>
            </p>
        </div>
    </div>
@endsection
