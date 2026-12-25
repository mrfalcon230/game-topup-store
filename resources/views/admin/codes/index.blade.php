@extends('layouts.admin')

@section('title', 'مخزون الأكواد')
@section('heading', 'مخزون الأكواد')
@section('subheading', 'الأكواد المتاحة والمسلّمة')

@section('content')
    <div class="mb-4 flex flex-wrap items-center gap-2">
        <a href="{{ route('admin.codes.export') }}" class="btn-ghost">{{ __('admin.codes.export') }}</a>
        <form method="POST" action="{{ route('admin.codes.import') }}" enctype="multipart/form-data" class="flex items-center gap-2">
            @csrf
            <input type="file" name="file" accept=".csv,text/csv" class="text-xs" required>
            <button class="btn-ghost">{{ __('admin.codes.import') }}</button>
        </form>
        <p class="text-xs text-ink-500">صيغة الملف: <span class="font-mono">sku,code</span></p>
    </div>

    <div class="grid gap-6 xl:grid-cols-[1.6fr_1fr]">
        <section class="card overflow-hidden overflow-x-auto">
            <table class="w-full text-sm">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-5 py-3 text-start font-medium">الكود</th>
                        <th class="px-3 py-3 text-start font-medium">المنتج</th>
                        <th class="px-3 py-3 text-start font-medium">الحالة</th>
                        <th class="px-5 py-3 text-start font-medium">اتسلّم</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($codes as $code)
                        <tr class="border-t border-ink-100">
                            <td class="px-5 py-3 font-mono text-xs">{{ $code->code }}</td>
                            <td class="px-3 py-3 text-ink-700">{{ $code->product->name }}</td>
                            <td class="px-3 py-3">
                                <span class="badge {{ $code->status->value === 'available' ? 'bg-emerald-50 text-emerald-700' : 'bg-ink-100 text-ink-500' }}">
                                    {{ $code->status->value === 'available' ? 'متاح' : 'اتسلّم' }}
                                </span>
                            </td>
                            <td class="px-5 py-3 text-xs text-ink-500">{{ $code->sold_at?->format('m-d H:i') ?? '—' }}</td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </section>

        <aside class="card h-fit p-6">
            <h2 class="text-sm font-bold">{{ __('admin.codes.add_title') }}</h2>
            <p class="mt-1 text-xs text-ink-500">كود في كل سطر.</p>
            <form method="POST" action="{{ route('admin.codes.store') }}" class="mt-4">
                @csrf
                <label class="label" for="product_id">المنتج</label>
                <select class="input" id="product_id" name="product_id" required>
                    @foreach ($products as $product)
                        <option value="{{ $product->id }}">{{ $product->name }}</option>
                    @endforeach
                </select>

                <label class="label mt-3" for="codes">{{ __('admin.codes.codes') }}</label>
                <textarea class="input font-mono text-xs" id="codes" name="codes" rows="6" placeholder="ABCD-1234-EFGH" required></textarea>
                @error('codes')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror

                <button class="btn-primary mt-4 w-full">{{ __('admin.codes.add') }}</button>
            </form>
        </aside>
    </div>

    <div class="mt-4">{{ $codes->links() }}</div>
@endsection
