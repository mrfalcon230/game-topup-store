@extends('layouts.admin')

@section('title', __('admin.settings.theme_preview_title'))

@section('heading', __('admin.settings.theme_preview_heading').' '.$label)
@section('subheading', __('admin.settings.theme_preview_subheading'))

@section('content')
    @php
        $__product = \App\Models\Product::query()->orderBy('id')->value('id');
        $__urls = [
            __('admin.settings.theme_preview_home') => route('store.index', ['theme' => $theme]),
            __('admin.settings.theme_preview_product') => $__product ? route('store.show', ['product' => $__product, 'theme' => $theme]) : null,
        ];
    @endphp

    <div class="mb-4 flex flex-wrap items-center gap-2">
        @foreach ($themes as $key => $item)
            <a href="{{ route('admin.settings.theme-preview', $key) }}"
               class="chip {{ $key === $theme ? 'chip--on' : '' }}">{{ __('admin.settings.theme_'.$key) }}</a>
        @endforeach
        <a href="{{ route('admin.settings.edit') }}" class="chip">{{ __('admin.settings.back') }}</a>
    </div>

    <div class="grid gap-4 xl:grid-cols-2">
        @foreach ($__urls as $name => $url)
            @continue($url === null)
            <section class="card overflow-hidden">
                <div class="flex items-center justify-between gap-3 border-b border-ink-100 px-4 py-3">
                    <h2 class="text-sm font-bold text-ink-900">{{ $name }}</h2>
                    <a href="{{ $url }}" target="_blank" rel="noopener" class="text-xs font-semibold text-ink-600 underline">{{ __('admin.settings.theme_preview_open') }}</a>
                </div>
                <iframe src="{{ $url }}" title="{{ $name }} — {{ $label }}" loading="lazy"
                        class="h-[720px] w-full bg-white" style="border:0"></iframe>
            </section>
        @endforeach
    </div>

    <section class="card mt-4 p-4">
        <h2 class="text-sm font-bold text-ink-900">{{ __('admin.settings.theme_preview_mobile') }}</h2>
        <p class="mt-1 text-xs text-ink-500">{{ __('admin.settings.theme_preview_mobile_hint') }}</p>
        <div class="mt-3 w-[390px] max-w-full overflow-hidden rounded-xl border border-ink-100">
            <iframe src="{{ route('store.index', ['theme' => $theme]) }}" title="موبايل — {{ $label }}" loading="lazy"
                    class="h-[720px] w-[390px]" style="border:0"></iframe>
        </div>
    </section>
@endsection
