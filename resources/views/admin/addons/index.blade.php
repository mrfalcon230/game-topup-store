@extends('layouts.admin')

@section('title', __('admin.addons.title'))

@section('heading', __('admin.addons.title'))

@section('content')
    <div class="mb-6 flex flex-col gap-4 md:flex-row md:items-end md:justify-between">
        <div>
            <h2 class="text-xl font-bold text-ink-900">{{ __('admin.addons.title') }}</h2>
            <p class="mt-1 max-w-2xl text-sm text-ink-500">
                {{ __('admin.addons.intro') }}
            </p>
        </div>

        @can('manage-addons')
            <form method="POST" action="{{ route('admin.addons.store') }}" enctype="multipart/form-data"
                  class="flex w-full items-end gap-2 md:w-auto">
                @csrf
                <label class="min-w-0 flex-1 text-xs text-ink-500 md:flex-none">
                    {{ __('admin.addons.upload_hint', ['size' => $archiveLimitMb]) }}
                    <input type="file" name="archive" accept=".zip,application/zip" required
                           class="mt-1 block w-full max-w-[220px] text-xs">
                </label>
                <button class="btn-primary shrink-0 px-4 text-sm">{{ __('admin.addons.upload_button') }}</button>
            </form>
        @endcan
    </div>

    @error('archive')
        <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $message }}</p>
    @enderror

    @error('addon')
        <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $message }}</p>
    @enderror

    @if ($addons->isEmpty())
        <section class="card px-4 py-10 text-center text-sm text-ink-500">
            {{ __('admin.addons.empty') }}
        </section>
    @else
        {{-- A phone cannot scroll a five-column table sideways and still read it,
             so the rows become cards below md and the table takes over above. --}}
        <section class="hidden card overflow-x-auto md:block">
            <table class="w-full text-sm">
                <thead>
                    <tr class="border-b border-ink-100 text-xs text-ink-500">
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.addons.col_name') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.addons.col_description') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.addons.col_version') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.addons.col_status') }}</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.addons.col_actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($addons as $addon)
                        <tr class="border-b border-ink-50 align-top">
                            <td class="px-4 py-3">
                                <p class="font-semibold text-ink-900">{{ $addon->name }}</p>
                                <p class="text-xs text-ink-400" dir="ltr">{{ $addon->slug }}</p>
                            </td>
                            <td class="max-w-md px-4 py-3 text-ink-600">{{ $addon->descriptionIn() ?: '—' }}</td>
                            <td class="px-4 py-3 text-ink-600" dir="ltr">{{ $addon->version }}</td>
                            <td class="px-4 py-3">
                                @include('admin.addons.partials.status', ['addon' => $addon])
                            </td>
                            <td class="px-4 py-3">
                                @include('admin.addons.partials.actions', ['addon' => $addon])
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <div class="space-y-3 md:hidden">
            @foreach ($addons as $addon)
                <section class="card p-4">
                    <div class="flex items-start justify-between gap-3">
                        <div class="min-w-0">
                            <p class="font-semibold text-ink-900">{{ $addon->name }}</p>
                            <p class="text-xs text-ink-400" dir="ltr">{{ $addon->slug }} · {{ $addon->version }}</p>
                        </div>
                        @include('admin.addons.partials.status', ['addon' => $addon])
                    </div>

                    @if (filled($addon->descriptionIn()))
                        <p class="mt-2 text-sm text-ink-600">{{ $addon->descriptionIn() }}</p>
                    @endif

                    <div class="mt-3 border-t border-ink-50 pt-3">
                        @include('admin.addons.partials.actions', ['addon' => $addon])
                    </div>
                </section>
            @endforeach
        </div>
    @endif
@endsection
