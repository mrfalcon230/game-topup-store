@extends('layouts.admin')

@section('title', __('admin.notifications.title'))
@section('heading', __('admin.notifications.title'))
@section('subheading', __('admin.notifications.subtitle'))

@section('content')
    @php
        $statusLabel = match ($settings->status) {
            'ok' => __('admin.notifications.status_ok'),
            'failed' => __('admin.notifications.status_failed'),
            default => __('admin.notifications.status_untested'),
        };
        $statusClass = match ($settings->status) {
            'ok' => 'bg-emerald-50 text-emerald-700',
            'failed' => 'bg-rose-50 text-rose-700',
            default => 'bg-ink-100 text-ink-600',
        };
    @endphp

    <form method="POST" action="{{ route('admin.notifications.update') }}" class="card max-w-3xl p-6">
        @csrf
        @method('PUT')

        <div class="flex items-center justify-between gap-3">
            <h2 class="text-sm font-bold">{{ __('admin.notifications.bot_section') }}</h2>
            <span class="badge {{ $statusClass }}">{{ $statusLabel }}</span>
        </div>

        <div class="mt-4 grid gap-4">
            <div>
                <label class="label" for="bot_token">{{ __('admin.notifications.bot_token') }}</label>
                <input class="input font-mono" id="bot_token" name="bot_token" autocomplete="off" dir="ltr"
                       placeholder="{{ $settings->maskedToken() ?? '123456789:AA…' }}">
                <p class="mt-1 text-xs text-ink-500">
                    {{ __('admin.notifications.bot_token_hint') }}
                    — {{ $settings->maskedToken() ? __('admin.notifications.stored').' '.$settings->maskedToken() : __('admin.notifications.not_stored') }}
                </p>
            </div>

            <div>
                <label class="label" for="chat_id">{{ __('admin.notifications.chat_id') }}</label>
                <input class="input font-mono" id="chat_id" name="chat_id" autocomplete="off" dir="ltr"
                       placeholder="{{ $settings->maskedChat() ?? '-1001234567890' }}">
                <p class="mt-1 text-xs text-ink-500">
                    {{ __('admin.notifications.chat_id_hint') }}
                    — {{ $settings->maskedChat() ? __('admin.notifications.stored').' '.$settings->maskedChat() : __('admin.notifications.not_stored') }}
                </p>
            </div>

            <label class="flex items-center gap-2 text-sm">
                <input type="checkbox" name="enabled" value="1" @checked($settings->enabled)>
                {{ __('admin.notifications.master_switch') }}
            </label>
            <p class="-mt-2 text-xs text-ink-500">{{ __('admin.notifications.master_switch_hint') }}</p>
        </div>

        <div class="mt-6 border-t border-ink-100 pt-5">
            <div class="flex items-center justify-between gap-3">
                <h3 class="text-sm font-bold">{{ __('admin.notifications.types') }}</h3>
                <label class="flex items-center gap-2 text-xs text-ink-600">
                    <input type="checkbox" data-select-all-types>
                    {{ __('admin.notifications.select_all') }}
                </label>
            </div>
            <p class="mt-1 text-xs text-ink-500">{{ __('admin.notifications.types_hint') }}</p>

            <div class="mt-3 grid gap-2 sm:grid-cols-2">
                @foreach ($types as $key)
                    <label class="flex items-center gap-2 rounded-lg border border-ink-100 px-3 py-2 text-sm">
                        <input type="checkbox" name="types[]" value="{{ $key }}"
                               data-type-checkbox @checked(in_array($key, $selected, true))>
                        {{ \App\Models\TelegramSetting::label($key) }}
                    </label>
                @endforeach
            </div>
        </div>

        <button class="btn-primary mt-6">{{ __('admin.notifications.save') }}</button>
    </form>

    <div class="mt-6 grid max-w-3xl gap-4 sm:grid-cols-2">
        <form method="POST" action="{{ route('admin.notifications.test') }}" class="card p-5">
            @csrf
            <h3 class="text-sm font-bold">{{ __('admin.notifications.send_test') }}</h3>
            <p class="mt-1 text-xs text-ink-500">{{ $settings->last_tested_at?->format('Y-m-d H:i') ?? '—' }}</p>
            <button class="btn-ghost mt-3 w-full">{{ __('admin.notifications.send_test') }}</button>
        </form>

        <div class="card p-5">
            <h3 class="text-sm font-bold">{{ __('admin.notifications.webhook') }}</h3>
            <p class="mt-1 break-all text-xs text-ink-500" dir="ltr">{{ $webhookUrl }}</p>
            <div class="mt-3 flex gap-2">
                <form method="POST" action="{{ route('admin.notifications.webhook') }}">
                    @csrf
                    <button class="btn-ghost">{{ __('admin.notifications.register_webhook') }}</button>
                </form>
                <form method="POST" action="{{ route('admin.notifications.webhook.delete') }}">
                    @csrf
                    @method('DELETE')
                    <button class="btn-ghost text-rose-700">{{ __('admin.notifications.delete_webhook') }}</button>
                </form>
            </div>
        </div>
    </div>

    <section class="card mt-6 max-w-3xl overflow-hidden overflow-x-auto">
        <h3 class="border-b border-ink-100 px-5 py-3 text-sm font-bold">{{ __('admin.notifications.log') }}</h3>
        @if ($attempts->isEmpty())
            <p class="px-5 py-8 text-center text-sm text-ink-500">{{ __('admin.notifications.log_empty') }}</p>
        @else
            <table class="w-full text-sm">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-4 py-2 text-start font-medium">{{ __('admin.notifications.col_time') }}</th>
                        <th class="px-4 py-2 text-start font-medium">{{ __('admin.notifications.col_type') }}</th>
                        <th class="px-4 py-2 text-start font-medium">{{ __('admin.notifications.col_result') }}</th>
                        <th class="px-4 py-2 text-start font-medium">{{ __('admin.notifications.col_error') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($attempts as $attempt)
                        <tr class="border-t border-ink-100">
                            <td class="px-4 py-2 text-xs text-ink-500">{{ $attempt->created_at?->format('Y-m-d H:i') }}</td>
                            <td class="px-4 py-2">{{ \App\Models\TelegramSetting::label($attempt->type) }}</td>
                            <td class="px-4 py-2">
                                <span class="badge {{ $attempt->ok ? 'bg-emerald-50 text-emerald-700' : 'bg-rose-50 text-rose-700' }}">
                                    {{ $attempt->ok ? __('admin.notifications.sent') : __('admin.notifications.failed') }}
                                </span>
                            </td>
                            <td class="px-4 py-2 text-xs text-ink-500">{{ $attempt->error ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif
    </section>
@endsection
