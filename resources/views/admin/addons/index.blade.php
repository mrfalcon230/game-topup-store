@extends('layouts.admin')

@section('title', __('admin.addons.title'))
@section('heading', __('admin.addons.title'))
@section('subheading', __('admin.addons.subtitle'))

@section('content')
    <form method="POST" action="{{ route('admin.addons.store') }}" enctype="multipart/form-data" class="card max-w-3xl p-6">
        @csrf
        <h2 class="text-sm font-bold">{{ __('admin.addons.upload') }}</h2>
        <p class="mt-1 text-xs text-ink-500">{{ __('admin.addons.upload_hint') }}</p>

        <div class="mt-4 flex flex-wrap items-center gap-3">
            <input type="file" name="archive" accept=".zip" required class="input max-w-sm">
            <button class="btn-primary">{{ __('admin.addons.upload_button') }}</button>
        </div>
        @error('archive')<p class="mt-2 text-xs text-rose-600">{{ $message }}</p>@enderror
    </form>

    <section class="card mt-5 max-w-3xl">
        <h2 class="border-b border-ink-100 px-5 py-3 text-sm font-bold">{{ __('admin.addons.title') }}</h2>

        @if ($addons->isEmpty())
            <p class="px-5 py-8 text-center text-sm text-ink-500">{{ __('admin.addons.empty') }}</p>
        @else
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-ink-100 text-xs text-ink-500">
                        <th class="px-4 py-2 text-start font-medium">{{ __('admin.addons.col_name') }}</th>
                        <th class="px-4 py-2 text-start font-medium">{{ __('admin.addons.col_version') }}</th>
                        <th class="px-4 py-2 text-start font-medium">{{ __('admin.addons.col_status') }}</th>
                        <th class="px-4 py-2 text-start font-medium">{{ __('admin.addons.col_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($addons as $addon)
                        <tr class="border-t border-ink-100">
                            <td class="px-4 py-3">
                                <p class="font-semibold">{{ $addon->name }}</p>
                                <p class="text-xs text-ink-500 font-mono">{{ $addon->slug }}</p>
                                @if ($addon->last_error)
                                    <p class="mt-1 text-xs text-rose-600">{{ $addon->last_error }}</p>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-xs text-ink-600">{{ $addon->version }}</td>
                            <td class="px-4 py-3">
                                @if ($addon->failures >= 3 && ! $addon->enabled)
                                    <span class="badge bg-rose-50 text-rose-700">{{ __('admin.addons.failed') }}</span>
                                @elseif ($addon->enabled)
                                    <span class="badge bg-emerald-50 text-emerald-700">{{ __('admin.addons.on') }}</span>
                                @else
                                    <span class="badge bg-ink-50 text-ink-700">{{ __('admin.addons.off') }}</span>
                                @endif
                            </td>
                            <td class="px-4 py-3">
                                <div class="flex flex-wrap items-center gap-2">
                                    <form method="POST" action="{{ route('admin.addons.toggle', $addon->slug) }}">
                                        @csrf
                                        <button class="btn-ghost text-xs">{{ $addon->enabled ? __('admin.addons.disable') : __('admin.addons.enable') }}</button>
                                    </form>
                                    <form method="POST" action="{{ route('admin.addons.destroy', $addon->slug) }}"
                                          data-confirm="{{ __('admin.addons.remove_confirm') }}">
                                        @csrf
                                        @method('DELETE')
                                        <button class="btn-ghost text-xs text-rose-700">{{ __('admin.addons.remove') }}</button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endif

        <p class="border-t border-ink-100 px-5 py-3 text-xs text-ink-500">
            {{ __('admin.addons.path_hint') }} <span class="font-mono">{{ $path }}</span>
        </p>
    </section>
@endsection
