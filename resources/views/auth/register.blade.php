@extends('layouts.store')

@section('title', 'إنشاء حساب جديد في توب أب')

@section('content')
    <div class="mx-auto max-w-md">
        <div class="card p-7">
            <h1 class="text-xl font-bold">حساب جديد</h1>
            <p class="mt-1 text-sm text-ink-500">دقيقة واحدة وتقدر تشتري.</p>

            <form method="POST" action="{{ route('register.store') }}" class="mt-6 space-y-4">
                @csrf
                <div>
                    <label class="label" for="name">الاسم</label>
                    <input class="input" id="name" name="name" value="{{ old('name') }}" required>
                    @error('name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="email">البريد الإلكتروني</label>
                    <input class="input" id="email" type="email" name="email" value="{{ old('email') }}" required>
                    @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password">كلمة المرور</label>
                    <input class="input" id="password" type="password" name="password" required>
                    @error('password')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="password_confirmation">تأكيد كلمة المرور</label>
                    <input class="input" id="password_confirmation" type="password" name="password_confirmation" required>
                </div>
                <button class="btn-primary w-full">إنشاء الحساب</button>
            </form>
        </div>
    </div>
@endsection
