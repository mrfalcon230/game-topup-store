@extends('layouts.store')

@section('title', __('pages.auth.register_title'))

@section('content')
    <div class="mx-auto max-w-md">
        <div class="card p-7">
            <h1 class="text-xl font-bold">{{ __('pages.auth.register_heading') }}</h1>
            <p class="mt-1 text-sm text-ink-500">{{ __('pages.auth.register_lead') }}</p>

            <form method="POST" action="{{ route('register.store') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="label" for="name">{{ __('pages.auth.name') }}</label>
                    <input class="input" id="name" name="name" value="{{ old('name') }}" required>
                    @error('name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="email">{{ __('pages.auth.email') }}</label>
                    <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required>
                    @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password">{{ __('pages.auth.password') }}</label>
                    <input class="input" id="password" type="password" name="password" required>
                    @error('password')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password_confirmation">{{ __('pages.auth.password_confirmation') }}</label>
                    <input class="input" id="password_confirmation" type="password" name="password_confirmation" required>
                </div>
                <button class="btn-primary w-full">{{ __('pages.auth.register_submit') }}</button>
            </form>
        </div>
    </div>
@endsection
