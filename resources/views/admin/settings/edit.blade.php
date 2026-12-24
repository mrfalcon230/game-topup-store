@extends('layouts.admin')

@section('title', 'الإعدادات')
@section('heading', 'إعدادات المتجر')
@section('subheading', 'بيانات تظهر للعميل')

@section('content')
    <form method="POST" action="{{ route('admin.settings.update') }}" class="card max-w-2xl p-6">
        @csrf
        @method('PUT')

        <div class="grid gap-4 sm:grid-cols-2">
            <div>
                <label class="label" for="store_name">اسم المتجر</label>
                <input class="input" id="store_name" name="store_name" value="{{ old('store_name', $settings['store_name']) }}" required>
                @error('store_name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="support_email">إيميل الدعم <span class="text-ink-500">(اختياري)</span></label>
                <input class="input" id="support_email" type="email" name="support_email" value="{{ old('support_email', $settings['support_email']) }}">
                @error('support_email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="low_stock_threshold">حد التنبيه للمخزون</label>
                <input class="input" id="low_stock_threshold" type="number" min="1" max="50" name="low_stock_threshold" value="{{ old('low_stock_threshold', $settings['low_stock_threshold']) }}" required>
                @error('low_stock_threshold')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label class="label" for="delivery_note">ملاحظة التسليم</label>
                <input class="input" id="delivery_note" name="delivery_note" value="{{ old('delivery_note', $settings['delivery_note']) }}">
            </div>
        </div>

        <button class="btn-primary mt-6">حفظ</button>
    </form>
@endsection
