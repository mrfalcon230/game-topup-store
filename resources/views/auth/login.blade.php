@extends('layouts.store')

@section('title', __('pages.auth.login_title'))

@section('content')
    <div class="mx-auto max-w-md">
        <div class="card p-7">
            <h1 class="text-xl font-bold">{{ __('pages.auth.login_heading') }}</h1>
            <p class="mt-1 text-sm s-mid">{{ __('pages.auth.login_lead') }}</p>

            <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="label" for="email">{{ __('pages.auth.email') }}</label>
                    <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
                    @error('email')<p class="mt-1 text-xs s-off">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password">{{ __('pages.auth.password') }}</label>
                    <input class="input" id="password" type="password" name="password" required>
                    @error('password')<p class="mt-1 text-xs s-off">{{ $message }}</p>@enderror
                    <a href="{{ route('password.request') }}" class="mt-2 inline-block text-xs s-brand-fg hover:underline">{{ __('pages.auth.forgot_link') }}</a>
                </div>
                <button class="btn-primary w-full">{{ __('pages.auth.login_submit') }}</button>
            </form>

            @include('store.partials.social')

            @if (session('status'))
                <p class="mt-4 rounded-xl border s-ok-line s-ok-soft p-3 text-sm s-ok">{{ session('status') }}</p>
            @endif

            <p class="mt-4 text-center text-xs s-mid">
                {{ __('pages.auth.no_account') }} <a href="{{ route('register') }}" class="s-brand-fg hover:underline">{{ __('pages.auth.sign_up') }}</a>
            </p>
        </div>
    </div>
@endsection
