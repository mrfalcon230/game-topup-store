@extends('layouts.admin')

@section('title', 'الفئات')

@section('content')
    @php($ui = \App\Support\Ui::class)

    <div class="mb-6 flex flex-wrap items-end justify-between gap-3">
        <div>
            <h2 class="text-xl font-bold text-ink-900">{{ __('admin.categories.tree') }}</h2>
            <p class="mt-1 max-w-2xl text-sm text-ink-500">
                فئة رئيسية وتحتها فئات فرعية. القائمة اللي بيشوفها الزائر في المتجر بتتبني من الشجرة دي،
                مش من قايمة ثابتة في الكود.
            </p>
        </div>
        <nav class="flex items-center gap-1.5 text-xs text-ink-500" aria-label="مسار الصفحة">
            <a href="{{ route('admin.dashboard') }}" class="hover:text-ink-900">{{ __('pages.layout.dashboard') }}</a>
            <span aria-hidden="true">/</span>
            <a href="{{ route('admin.products.index') }}" class="hover:text-ink-900">{{ __('pages.track.products') }}</a>
            <span aria-hidden="true">/</span>
            <span class="font-medium text-ink-900">{{ __('admin.roles.resources.categories') }}</span>
        </nav>
    </div>

    @if (session('status'))
        <p class="mb-4 rounded-xl border border-ink-100 bg-white px-4 py-3 text-sm text-ink-700">{{ session('status') }}</p>
    @endif

    @error('category')
        <p class="mb-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-700">{{ $message }}</p>
    @enderror

    <div class="grid gap-6 lg:grid-cols-[minmax(0,1.5fr)_minmax(0,1fr)]">
        <section class="card p-5">
            <div class="mb-4 flex items-center justify-between gap-3">
                <h2 class="text-sm font-bold text-ink-900">{{ __('pages.home.filter_sort') }}</h2>
                <p class="text-xs text-ink-500">اسحب الفئة من المقبض لتغيير ترتيبها.</p>
            </div>

            <form method="POST" action="{{ route('admin.categories.reorder') }}" id="cat-reorder">
                @csrf
                <input type="hidden" name="ids" id="cat-order" value="{{ $roots->pluck('id')->implode(',') }}">
            </form>

            <div class="space-y-3" id="cat-tree">
                @forelse ($roots as $root)
                    <div class="rounded-xl border border-ink-100" data-cat-row="{{ $root->id }}">
                        <div class="flex flex-wrap items-center gap-2 px-3 py-2.5">
                            <span class="cursor-grab select-none rounded-lg border border-ink-100 px-2 py-1 text-ink-500" data-cat-handle title="اسحب للترتيب">⋮⋮</span>
                            <span class="grid h-8 w-8 place-items-center rounded-lg bg-ink-50 text-ink-700">
                                {{-- Unescaped on purpose: Ui::icon() returns an <svg> from a whitelist of names, never user input. --}}
                                {!! $ui::icon($root->icon ?? 'box', 18) !!}
                            </span>
                            @if ($root->image_path)
                                <img src="{{ \Illuminate\Support\Facades\Storage::disk('public')->url($root->image_path) }}" alt="" class="h-8 w-8 rounded-lg object-cover">
                            @endif
                            <span class="min-w-0 truncate font-medium text-ink-900" title="{{ $root->name }}">{{ $root->name }}</span>
                            <span class="min-w-0 truncate text-xs text-ink-500">/{{ $root->slug }}</span>
                            @unless ($root->visible)
                                <span class="badge bg-amber-50 text-amber-700">{{ __('admin.categories.hidden') }}</span>
                            @endunless
                            <span class="ms-auto flex items-center gap-1">
                                <a href="{{ route('admin.categories.index', ['edit' => $root->id]) }}" class="btn-ghost px-2 py-1 text-xs">تعديل</a>
                                <form method="POST" action="{{ route('admin.categories.destroy', $root) }}"
                                      data-confirm="تحذف فئة «{{ $root->name }}»؟ {{ $root->products_count }} منتج مربوط بيها.">
                                    @csrf
                                    @method('DELETE')
                                    <button class="btn-ghost px-2 py-1 text-xs text-rose-600">حذف</button>
                                </form>
                            </span>
                        </div>

                        @if ($root->children->isNotEmpty())
                            <ul class="border-t border-ink-100 px-3 py-2 text-sm">
                                @foreach ($root->children as $child)
                                    <li class="flex flex-wrap items-center gap-2 py-1.5 ps-4">
                                        <span class="text-ink-500">↳</span>
                                        <span class="grid h-6 w-6 place-items-center rounded-md bg-ink-50 text-ink-600">
                                            {{-- Unescaped on purpose: whitelisted icon name, see Ui::icon(). --}}
                                            {!! $ui::icon($child->icon ?? 'tag', 14) !!}
                                        </span>
                                        <span class="min-w-0 truncate text-ink-700" title="{{ $child->name }}">{{ $child->name }}</span>
                                        <span class="text-xs text-ink-500">({{ $child->products_count }} منتج)</span>
                                        @unless ($child->visible)
                                            <span class="badge bg-amber-50 text-amber-700">مخفية</span>
                                        @endunless
                                        <span class="ms-auto flex items-center gap-1">
                                            <a href="{{ route('admin.categories.index', ['edit' => $child->id]) }}" class="btn-ghost px-2 py-1 text-xs">تعديل</a>
                                            <form method="POST" action="{{ route('admin.categories.destroy', $child) }}"
                                                  data-confirm="تحذف فئة «{{ $child->name }}»؟ {{ $child->products_count }} منتج مربوط بيها.">
                                                @csrf
                                                @method('DELETE')
                                                <button class="btn-ghost px-2 py-1 text-xs text-rose-600">حذف</button>
                                            </form>
                                        </span>
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                @empty
                    <p class="text-sm text-ink-500">مفيش فئات لسه.</p>
                @endforelse
            </div>
        </section>

        <section class="card p-5">
            <h2 class="mb-4 text-sm font-bold text-ink-900">
                {{ $editing ? 'تعديل «'.$editing->name.'»' : 'فئة جديدة' }}
            </h2>

            <form method="POST"
                  action="{{ $editing ? route('admin.categories.update', $editing) : route('admin.categories.store') }}"
                  enctype="multipart/form-data"
                  class="space-y-4">
                @csrf
                @if ($editing)
                    @method('PUT')
                @endif

                <div>
                    <label class="label" for="name">{{ __('validation.attributes.name') }}</label>
                    <input class="input" id="name" name="name" value="{{ old('name', $editing->name ?? '') }}" required>
                    @error('name') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="label" for="parent_id">{{ __('validation.attributes.parent_id') }}</label>
                    <select class="input" id="parent_id" name="parent_id">
                        <option value="">— فئة رئيسية —</option>
                        @foreach ($parents as $parent)
                            @continue($editing && $parent->id === $editing->id)
                            <option value="{{ $parent->id }}" @selected((int) old('parent_id', $editing->parent_id ?? 0) === $parent->id)>
                                {{ $parent->name }}
                            </option>
                        @endforeach
                    </select>
                    @error('parent_id') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                {{-- The icon is stored by name; the modal is the picker. --}}
                <div>
                    <label class="label" for="icon">{{ __('admin.categories.icon') }}</label>
                    <div class="flex items-center gap-2">
                        <span id="icon-preview" class="grid h-10 w-10 place-items-center rounded-xl border border-ink-100 bg-ink-50 text-ink-700">
                            {{-- Unescaped on purpose: whitelisted icon name, see Ui::icon(). --}}
                            {!! $ui::icon(old('icon', $editing->icon ?? 'box'), 20) !!}
                        </span>
                        <input class="input font-mono" id="icon" name="icon" value="{{ old('icon', $editing->icon ?? '') }}" placeholder="gamepad" readonly>
                        <button type="button" class="btn-ghost shrink-0" data-icon-open>{{ __('admin.categories.choose') }}</button>
                    </div>
                    @error('icon') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror
                </div>

                {{-- A real file upload, with a preview before saving. --}}
                <div>
                    <label class="label" for="image">{{ __('admin.categories.image') }}</label>
                    <div class="rounded-xl border border-dashed border-ink-200 p-3" data-drop>
                        <div class="flex flex-wrap items-center gap-3">
                            <input type="file" id="image" name="image" accept="image/jpeg,image/png,image/webp" class="sr-only" data-file-input>
                            <label for="image" class="btn-ghost cursor-pointer">
                                <span aria-hidden="true">📷</span> اختار صورة
                            </label>
                            <span class="text-xs text-ink-500" data-file-name>مفيش صورة مختارة</span>
                        </div>
                        <p class="mt-1 text-xs text-ink-500">JPG أو PNG أو WebP، ٢ ميجا كحد أقصى.</p>
                        <img id="image-preview"
                             src="{{ $editing && $editing->image_path ? \Illuminate\Support\Facades\Storage::disk('public')->url($editing->image_path) : '' }}"
                             alt=""
                             class="mt-2 hidden h-24 w-24 rounded-xl object-cover">
                    </div>
                    @error('image') <p class="mt-1 text-xs text-rose-600">{{ $message }}</p> @enderror

                    @if ($editing && $editing->image_path)
                        <label class="mt-2 flex items-center gap-2 text-xs text-ink-600">
                            <input type="checkbox" name="remove_image" value="1" class="h-4 w-4 accent-brand-600">
                            {{ __('admin.categories.clear_image') }}
                        </label>
                    @endif
                </div>

                <label class="flex items-center gap-2 text-sm text-ink-700">
                    <input type="checkbox" name="visible" value="1" class="h-4 w-4 accent-brand-600"
                           @checked(old('visible', $editing->visible ?? true))>
                    {{ __('admin.categories.visible') }}
                </label>

                <button class="btn-primary w-full">{{ $editing ? 'حفظ التعديل' : 'إضافة الفئة' }}</button>
            </form>

            <p class="mt-4 text-xs text-ink-500">الحذف بيترفض لو الفئة فيها منتجات أو فئات فرعية.</p>
        </section>
    </div>

    {{-- Icon library: 41 Lucide paths, drawn from Ui::icon. --}}
    <div id="icon-modal" class="fixed inset-0 z-50 hidden items-center justify-center bg-ink-900/50 p-4">
        <div class="w-full max-w-2xl rounded-2xl bg-white p-5 shadow-xl">
            <div class="mb-3 flex items-center justify-between gap-3">
                <h3 class="text-sm font-bold text-ink-900">{{ __('admin.categories.icon_library') }}</h3>
                <button type="button" class="btn-ghost px-2 py-1 text-xs" data-icon-close>{{ __('admin.categories.close') }}</button>
            </div>

            <input class="input mb-3" id="icon-search" placeholder="ابحث… (مثال: ألعاب، هدية، محفظة)">

            <div class="grid max-h-80 grid-cols-6 gap-2 overflow-y-auto" id="icon-grid">
                @foreach ($ui::ICONS as $name)
                    <button type="button"
                            class="flex flex-col items-center gap-1 rounded-xl border border-ink-100 p-2 text-ink-700 hover:border-brand-500"
                            data-icon-pick="{{ $name }}"
                            data-icon-label="{{ $ui::ICON_LABELS[$name] ?? $name }}">
                        {{-- Unescaped on purpose: whitelisted icon name, see Ui::icon(). --}}
                        {!! $ui::icon($name, 22) !!}
                        <span class="text-[10px] text-ink-500">{{ $ui::ICON_LABELS[$name] ?? $name }}</span>
                    </button>
                @endforeach
            </div>
        </div>
    </div>
@endsection
