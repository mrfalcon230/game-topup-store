@extends('layouts.admin')

@section('title', __('admin.manual_payments.title'))
@section('heading', $method->exists ? __('admin.manual_payments.editing', ['name' => $method->name]) : __('admin.manual_payments.new'))
@section('subheading', __('admin.manual_payments.subheading'))

@section('content')
    <form method="POST"
          action="{{ $method->exists ? route('admin.manual-payments.update', $method) : route('admin.manual-payments.store') }}"
          enctype="multipart/form-data"
          class="card grid gap-4 p-5 md:grid-cols-2">
        @csrf
        @if ($method->exists)
            @method('PUT')
        @endif

        <label class="text-xs text-ink-500">{{ __('admin.manual_payments.name') }}
            <input name="name" value="{{ old('name', $method->name) }}" class="input mt-1 w-full" required>
            @error('name') <span class="text-red-600">{{ $message }}</span> @enderror
        </label>

        <label class="text-xs text-ink-500">{{ __('admin.manual_payments.currency') }}
            <select name="currency" class="input mt-1 w-full">
                @foreach ($currencies as $currency)
                    <option value="{{ $currency->value }}" @selected(old('currency', $method->currency?->value) === $currency->value)>{{ $currency->value }}</option>
                @endforeach
            </select>
            @error('currency') <span class="text-red-600">{{ $message }}</span> @enderror
        </label>

        <label class="text-xs text-ink-500">{{ __('admin.manual_payments.account_number') }}
            <input name="account_number" value="{{ old('account_number', $method->account_number) }}" class="input mt-1 w-full font-mono" required>
            @error('account_number') <span class="text-red-600">{{ $message }}</span> @enderror
        </label>

        <label class="text-xs text-ink-500">{{ __('admin.manual_payments.account_name') }}
            <input name="account_name" value="{{ old('account_name', $method->account_name) }}" class="input mt-1 w-full" required>
            @error('account_name') <span class="text-red-600">{{ $message }}</span> @enderror
        </label>

        <label class="text-xs text-ink-500 md:col-span-2">{{ __('admin.manual_payments.instructions') }}
            <textarea name="instructions" rows="3" class="input mt-1 w-full">{{ old('instructions', $method->instructions) }}</textarea>
            <span class="mt-1 block text-ink-400">{{ __('admin.manual_payments.instructions_hint') }}</span>
        </label>

        <label class="text-xs text-ink-500">{{ __('admin.manual_payments.min_amount', ['currency' => $method->currency?->value ?? '']) }}
            <input name="min_amount" value="{{ old('min_amount', $method->min_amount_minor === null ? '' : number_format($method->min_amount_minor / 100, 2, '.', '')) }}"
                   inputmode="decimal" class="input mt-1 w-full font-mono">
            @error('min_amount') <span class="text-red-600">{{ $message }}</span> @enderror
        </label>

        <label class="text-xs text-ink-500">{{ __('admin.manual_payments.max_amount', ['currency' => $method->currency?->value ?? '']) }}
            <input name="max_amount" value="{{ old('max_amount', $method->max_amount_minor === null ? '' : number_format($method->max_amount_minor / 100, 2, '.', '')) }}"
                   inputmode="decimal" class="input mt-1 w-full font-mono">
            @error('max_amount') <span class="text-red-600">{{ $message }}</span> @enderror
        </label>

        <label class="text-xs text-ink-500">{{ __('admin.manual_payments.fee') }}
            <select name="fee_type" class="input mt-1 w-full">
                <option value="none" @selected(old('fee_type', $method->fee_type) === 'none')>{{ __('admin.manual_payments.fee_none') }}</option>
                <option value="percent" @selected(old('fee_type', $method->fee_type) === 'percent')>{{ __('admin.manual_payments.fee_percent') }}</option>
                <option value="fixed" @selected(old('fee_type', $method->fee_type) === 'fixed')>{{ __('admin.manual_payments.fee_fixed') }}</option>
            </select>
        </label>

        <label class="text-xs text-ink-500">{{ __('admin.manual_payments.fee') }}
            <input name="fee_value" value="{{ old('fee_value', $method->fee_value) }}" inputmode="decimal" class="input mt-1 w-full font-mono">
            @error('fee_value') <span class="text-red-600">{{ $message }}</span> @enderror
        </label>

        <label class="text-xs text-ink-500">{{ __('admin.manual_payments.logo') }}
            <input type="file" name="logo" accept="image/*" class="input mt-1 w-full">
            <span class="mt-1 block text-ink-400">{{ __('admin.manual_payments.upload_logo') }}</span>
            @error('logo') <span class="text-red-600">{{ $message }}</span> @enderror
        </label>

        <label class="text-xs text-ink-500">{{ __('admin.manual_payments.qr') }}
            <input type="file" name="qr" accept="image/*" class="input mt-1 w-full">
            <span class="mt-1 block text-ink-400">{{ __('admin.manual_payments.upload_qr') }}</span>
            @error('qr') <span class="text-red-600">{{ $message }}</span> @enderror
        </label>

        <label class="text-xs text-ink-500">{{ __('admin.manual_payments.sort') }}
            <input name="sort" value="{{ old('sort', $method->sort ?? 0) }}" inputmode="numeric" class="input mt-1 w-full font-mono">
        </label>

        <label class="flex items-center gap-2 self-end text-xs">
            <input type="checkbox" name="is_active" value="1" @checked(old('is_active', $method->is_active ?? true)) class="h-4 w-4 accent-brand-600">
            {{ __('admin.manual_payments.active') }}
        </label>

        <div class="md:col-span-2 md:text-end">
            <button class="btn-primary">{{ __('admin.manual_payments.save_action') }}</button>
        </div>
    </form>
@endsection
