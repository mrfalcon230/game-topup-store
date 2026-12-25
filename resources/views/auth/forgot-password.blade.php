@extends('layouts.store')

@section('title', __('pages.auth.forgot_title'))

@section('content')
    <div class="mx-auto max-w-md">
        <div class="card p-7">
            <h1 class="text-xl font-bold">{{ __('pages.auth.forgot_heading') }}</h1>
            <p class="mt-1 text-sm text-ink-500">{{ __('pages.auth.forgot_lead') }}</p>

            @if (session('status'))
                <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
            @endif

            <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="label" for="email">{{ __('pages.auth.email') }}</label>
                    <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
                    @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <button class="btn-primary w-full" data-busy>{{ __('pages.auth.forgot_submit') }}</button>
            </form>

            <p class="mt-4 text-center text-xs text-ink-500">
                <a href="{{ route('login') }}" class="text-brand-600 hover:underline">{{ __('pages.auth.back_to_login') }}</a>
            </p>
        </div>
    </div>
@endsection
