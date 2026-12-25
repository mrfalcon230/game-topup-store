@extends('layouts.store')

@section('title', __('pages.auth.forgot_title'))

@section('content')
    <div class="mx-auto max-w-md">
        <div class="card p-7">
            <h1 class="text-xl font-bold">{{ __('pages.auth.forgot_heading') }}</h1>
            <p class="mt-1 text-sm s-mid">{{ __('pages.auth.forgot_lead') }}</p>

            @if (session('status'))
                <p class="mt-4 rounded-xl border s-ok-line s-ok-soft p-3 text-sm s-ok">{{ session('status') }}</p>
            @endif

            <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="label" for="email">{{ __('pages.auth.email') }}</label>
                    <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
                    @error('email')<p class="mt-1 text-xs s-off">{{ $message }}</p>@enderror
                </div>
                <button class="btn-primary w-full" data-busy>{{ __('pages.auth.forgot_submit') }}</button>
            </form>

            <p class="mt-4 text-center text-xs s-mid">
                <a href="{{ route('login') }}" class="s-brand-fg hover:underline">{{ __('pages.auth.back_to_login') }}</a>
            </p>
        </div>
    </div>
@endsection
