@can('manage-addons')
    <div class="flex flex-wrap items-center gap-2">
        @if ($addon->enabled)
            <form method="POST" action="{{ route('admin.addons.disable', $addon->slug) }}">
                @csrf
                <button class="btn-ghost px-3 text-xs">{{ __('admin.addons.btn_disable') }}</button>
            </form>
        @else
            <form method="POST" action="{{ route('admin.addons.enable', $addon->slug) }}">
                @csrf
                <button class="btn-primary px-3 text-xs">{{ __('admin.addons.btn_enable') }}</button>
            </form>
        @endif

        <form method="POST" action="{{ route('admin.addons.destroy', $addon->slug) }}"
              data-confirm="{{ __('admin.addons.remove_confirm', ['name' => $addon->name]) }}">
            @csrf
            @method('DELETE')
            <button class="btn-ghost px-3 text-xs text-rose-600">{{ __('admin.addons.remove') }}</button>
        </form>
    </div>
@else
    <p class="text-xs text-ink-400">{{ __('admin.addons.read_only') }}</p>
@endcan
