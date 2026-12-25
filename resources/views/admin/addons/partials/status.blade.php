@if ($addon->enabled)
    <span class="whitespace-nowrap rounded-full bg-emerald-50 px-2 py-0.5 text-xs font-medium text-emerald-700">{{ __('admin.addons.on') }}</span>
@else
    <span class="whitespace-nowrap rounded-full bg-ink-100 px-2 py-0.5 text-xs font-medium text-ink-600">{{ __('admin.addons.off') }}</span>
@endif

@if ($addon->failures > 0)
    <p class="mt-1 text-xs text-rose-600">{{ __('admin.addons.failed', ['count' => $addon->failures]) }}</p>
@endif

@if (filled($addon->last_error))
    <p class="mt-1 max-w-[16rem] break-words text-xs text-ink-500" dir="ltr">{{ $addon->last_error }}</p>
@endif
