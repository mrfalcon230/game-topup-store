@extends('layouts.admin')

@section('title', __('admin.settings.title'))
@section('heading', __('admin.settings.heading'))
@section('subheading', __('admin.settings.subheading'))

@section('content')
    @if (session('status'))
        <p class="mb-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('status') }}</p>
    @endif

    <form method="POST" action="{{ route('admin.settings.update') }}" class="grid max-w-4xl gap-5">
        @csrf
        @method('PUT')

        <section class="card p-6">
            <h2 class="text-sm font-bold text-ink-900">{{ __('admin.settings.store_section') }}</h2>
            <p class="mt-1 text-xs text-ink-500">{{ __('admin.settings.store_section_hint') }}</p>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="store_name">{{ __('admin.settings.store_name') }}</label>
                    <input class="input" id="store_name" name="store_name" value="{{ old('store_name', $settings['store_name']) }}" required>
                    @error('store_name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="support_email">{{ __('admin.settings.support_email') }} <span class="text-ink-500">{{ __('admin.settings.optional') }}</span></label>
                    <input class="input" id="support_email" type="email" dir="ltr" name="support_email" value="{{ old('support_email', $settings['support_email']) }}">
                    @error('support_email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="low_stock_threshold">{{ __('admin.settings.low_stock_threshold') }}</label>
                    <input class="input" id="low_stock_threshold" type="number" min="1" max="50" name="low_stock_threshold" value="{{ old('low_stock_threshold', $settings['low_stock_threshold']) }}" required>
                    @error('low_stock_threshold')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="delivery_note">{{ __('admin.settings.delivery_note') }}</label>
                    <input class="input" id="delivery_note" name="delivery_note" value="{{ old('delivery_note', $settings['delivery_note']) }}">
                    @error('delivery_note')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="card p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-ink-900">{{ __('admin.settings.currency_section') }}</h2>
                    <p class="mt-1 text-xs text-ink-500">{{ __('admin.settings.currency_section_hint') }}</p>
                </div>
                <a href="{{ route('admin.currencies.index') }}" class="btn-ghost text-xs">{{ __('admin.settings.rates_link') }}</a>
            </div>

            <div class="mt-4 grid gap-4 sm:grid-cols-2">
                <div>
                    <label class="label" for="default_currency">{{ __('admin.settings.default_currency') }}</label>
                    <select class="input" id="default_currency" name="default_currency">
                        @foreach ($currencies as $currency)
                            <option value="{{ $currency->value }}" @selected(old('default_currency', $settings['default_currency']) === $currency->value)>
                                {{ $currency->value }}
                            </option>
                        @endforeach
                    </select>
                    @error('default_currency')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <section class="card p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-ink-900">{{ __('admin.settings.gateways_section') }}</h2>
                    <p class="mt-1 text-xs text-ink-500">{{ __('admin.settings.gateways_section_hint') }}</p>
                </div>
                <a href="{{ route('admin.payments.index') }}" class="btn-ghost text-xs">{{ __('admin.settings.gateway_keys_link') }}</a>
            </div>

            @error('gateways')<p class="mt-3 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ $message }}</p>@enderror

            @php
                $checkedKeys = old('gateways', collect($gateways)->where('enabled', true)->pluck('key')->all());
            @endphp
            <div class="mt-4 grid gap-2 sm:grid-cols-2">
                @forelse ($gateways as $gateway)
                    <label class="flex items-center justify-between gap-3 rounded-xl border border-ink-100 px-4 py-3">
                        <span class="flex items-center gap-2">
                            <input type="checkbox" name="gateways[]" value="{{ $gateway['key'] }}"
                                   class="h-4 w-4 rounded border-ink-300"
                                   @checked(in_array($gateway['key'], $checkedKeys, true))>
                            <span class="text-sm text-ink-900">{{ $gateway['label'] }}</span>
                        </span>
                        @if ($gateway['configured'])
                            <span class="badge bg-emerald-50 text-emerald-700">{{ __('admin.settings.gateway_ready') }}</span>
                        @else
                            <span class="badge bg-amber-50 text-amber-700">{{ __('admin.settings.gateway_needs_keys') }}</span>
                        @endif
                    </label>
                @empty
                    <p class="text-xs text-ink-500">{{ __('admin.settings.gateways_empty') }}</p>
                @endforelse
            </div>
        </section>

        <section class="card p-6">
            <div class="flex flex-wrap items-start justify-between gap-3">
                <div>
                    <h2 class="text-sm font-bold text-ink-900">{{ __('admin.settings.theme_section') }}</h2>
                    <p class="mt-1 text-xs text-ink-500">{{ __('admin.settings.theme_section_hint') }}</p>
                </div>
            </div>
            @error('theme')<p class="mt-2 rounded-lg bg-rose-50 px-3 py-2 text-xs text-rose-700">{{ $message }}</p>@enderror

            <div class="mt-4 grid gap-3 sm:grid-cols-2">
                @foreach ($themes as $key => $theme)
                    <label class="flex gap-3 rounded-xl border border-ink-100 px-4 py-3">
                        <input type="radio" name="theme" value="{{ $key }}" class="mt-1 h-4 w-4"
                               @checked(old('theme', $settings['theme']) === $key)>
                        <span class="min-w-0">
                            <span class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-semibold text-ink-900">{{ __('admin.settings.theme_'.$key) }}</span>
                                <span class="badge bg-ink-50 text-ink-600">{{ $theme['mode'] === 'dark' ? __('admin.settings.theme_dark') : __('admin.settings.theme_light') }}</span>
                            </span>
                            <span class="mt-1 block text-xs text-ink-500">{{ __('admin.settings.theme_'.$key.'_note') }}</span>
                            <span class="mt-2 flex gap-1">
                                @foreach ($theme['swatches'] as $hex)
                                    <span class="h-4 w-4 rounded-full border border-ink-200" style="background: {{ $hex }}"></span>
                                @endforeach
                            </span>
                            <a href="{{ route('admin.settings.theme-preview', $key) }}" class="mt-2 inline-block text-xs font-semibold text-ink-900 underline">{{ __('admin.settings.theme_preview') }}</a>
                        </span>
                    </label>
                @endforeach
            </div>
        </section>
        <section class="card p-6">
            <h2 class="text-sm font-bold text-ink-900">{{ __('admin.settings.maintenance_section') }}</h2>
            <p class="mt-1 text-xs text-ink-500">{{ __('admin.settings.maintenance_section_hint') }}</p>

            <label class="mt-4 flex items-center gap-3 rounded-xl border border-ink-100 px-4 py-3">
                <input type="checkbox" name="maintenance_mode" value="1" class="h-4 w-4 rounded border-ink-300"
                       @checked(old('maintenance_mode', $settings['maintenance_mode']) === '1')>
                <span class="text-sm text-ink-900">{{ __('admin.settings.maintenance_toggle') }}</span>
            </label>

            <div class="mt-4">
                <label class="label" for="maintenance_message">{{ __('admin.settings.maintenance_message') }}</label>
                <input class="input" id="maintenance_message" name="maintenance_message" value="{{ old('maintenance_message', $settings['maintenance_message']) }}">
                @error('maintenance_message')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
        </section>

        <section class="card p-6">
            <h2 class="text-sm font-bold text-ink-900">{{ __('admin.settings.terms_section') }}</h2>
            <p class="mt-1 text-xs text-ink-500">{{ __('admin.settings.terms_section_hint') }}</p>

            <div class="mt-4 grid gap-4">
                <div>
                    <label class="label" for="terms_note">{{ __('admin.settings.terms_note') }}</label>
                    <textarea class="input" id="terms_note" name="terms_note" rows="3" placeholder="{{ __('admin.settings.terms_note_placeholder') }}">{{ old('terms_note', $settings['terms_note']) }}</textarea>
                    @error('terms_note')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
                <div>
                    <label class="label" for="privacy_note">{{ __('admin.settings.privacy_note') }}</label>
                    <textarea class="input" id="privacy_note" name="privacy_note" rows="3" placeholder="{{ __('admin.settings.privacy_note_placeholder') }}">{{ old('privacy_note', $settings['privacy_note']) }}</textarea>
                    @error('privacy_note')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>
            </div>
        </section>

        <div class="flex items-center gap-3">
            <button class="btn-primary">{{ __('admin.settings.save') }}</button>
            <a href="{{ route('admin.dashboard') }}" class="btn-ghost">{{ __('admin.settings.back') }}</a>
        </div>
    </form>
@endsection
