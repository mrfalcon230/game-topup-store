@extends('layouts.store')

@section('title', 'نسيت الباسورد')

@section('content')
    <div class="mx-auto max-w-md">
        <div class="card p-7">
            <h1 class="text-xl font-bold">نسيت الباسورد؟</h1>
            <p class="mt-1 text-sm text-ink-500">اكتب إيميلك وهنبعتلك لينك تغيّر بيه الباسورد.</p>

            @if (session('status'))
                <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 p-3 text-sm text-emerald-800">{{ session('status') }}</p>
            @endif

            <form method="POST" action="{{ route('password.email') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="label" for="email">البريد الإلكتروني</label>
                    <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required autofocus>
                    @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <button class="btn-primary w-full" data-busy>ابعت اللينك</button>
            </form>

            <p class="mt-4 text-center text-xs text-ink-500">
                <a href="{{ route('login') }}" class="text-brand-600 hover:underline">رجوع للدخول</a>
            </p>
        </div>
    </div>
@endsection
