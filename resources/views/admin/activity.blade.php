@extends('layouts.admin')

@section('title', 'سجل العمليات')
@section('heading', 'سجل العمليات')
@section('subheading', 'كل تعديل: مين عمله، على إيه، والقيمة قبل وبعد')

@section('content')
    <div class="space-y-4">
        <section class="card px-5 py-4 overflow-x-auto">
            <form method="GET" action="{{ route('admin.activity.index') }}" class="grid gap-3 md:grid-cols-5">
                <label class="text-xs text-ink-500">{{ __('admin.activity.filter_user') }}
                    <select name="user_id" class="input mt-1 w-full">
                        <option value="">{{ __('admin.reviews.filter_all') }}</option>
                        @foreach ($users as $user)
                            <option value="{{ $user->id }}" @selected(($filters['user_id'] ?? null) == $user->id)>{{ $user->name }} — {{ $user->email }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-xs text-ink-500">{{ __('admin.wallets.col_type') }}
                    <select name="subject_type" class="input mt-1 w-full">
                        <option value="">الكل</option>
                        @foreach ($types as $type => $label)
                            <option value="{{ $type }}" @selected(($filters['subject_type'] ?? null) === $type)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="text-xs text-ink-500">العملية
                    <select name="action" class="input mt-1 w-full">
                        <option value="">الكل</option>
                        <option value="created" @selected(($filters['action'] ?? null) === 'created')>{{ __('admin.activity.created') }}</option>
                        <option value="updated" @selected(($filters['action'] ?? null) === 'updated')>{{ __('admin.wallets.adjustment') }}</option>
                        <option value="deleted" @selected(($filters['action'] ?? null) === 'deleted')>{{ __('shop.cart.remove') }}</option>
                    </select>
                </label>
                <label class="text-xs text-ink-500">{{ __('admin.activity.filter_from') }}
                    <input type="text" name="from" value="{{ $filters['from'] ?? '' }}" placeholder="سنة-شهر-يوم" inputmode="numeric" dir="ltr" class="input mt-1 w-full text-start">
                    <span class="mt-1 block text-[11px] text-ink-400">{{ __('admin.activity.date_example') }}</span>
                </label>
                <label class="text-xs text-ink-500">{{ __('admin.activity.filter_to') }}
                    <input type="text" name="to" value="{{ $filters['to'] ?? '' }}" placeholder="سنة-شهر-يوم" inputmode="numeric" dir="ltr" class="input mt-1 w-full text-start">
                    <span class="mt-1 block text-[11px] text-ink-400">مثال: 2026-12-24</span>
                </label>
                <div class="md:col-span-5">
                    <button class="btn-primary">{{ __('admin.activity.show') }}</button>
                    <a href="{{ route('admin.activity.index') }}" class="btn-ghost">{{ __('admin.activity.clear') }}</a>
                </div>
            </form>
        </section>

        <section class="card overflow-hidden">
            <table class="is-dense w-full text-sm">
                <thead class="bg-ink-50 text-xs text-ink-500">
                    <tr>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.wallets.col_time') }}</th>
                        <th class="w-48 px-4 py-3 text-start font-medium">مين</th>
                        <th class="w-40 px-4 py-3 text-start font-medium">إيه</th>
                        <th class="px-4 py-3 text-start font-medium">العملية</th>
                        <th class="px-4 py-3 text-start font-medium">{{ __('admin.activity.col_change') }}</th>
                    </tr>
                </thead>
                <tbody>
                    @forelse ($logs as $log)
                        <tr class="border-t border-ink-100 align-top">
                            <td class="whitespace-nowrap px-4 py-3 text-xs text-ink-500" title="{{ $log->created_at->format('Y-m-d H:i:s') }}">{{ $log->created_at->format('Y-m-d H:i') }}</td>
                            <td class="max-w-48 px-4 py-3 text-xs">
                                <span class="block truncate" title="{{ $log->user?->name ?? 'النظام' }}">{{ $log->user?->name ?? 'النظام' }}</span>
                                <span class="block truncate text-ink-500" title="{{ $log->user?->email }}">{{ $log->user?->email }}</span>
                            </td>
                            <td class="max-w-40 px-4 py-3 text-xs">
                                @php $subject = \App\Support\ActivityLabels::subject(class_basename($log->subject_type)); @endphp
                                <span class="block truncate" title="{{ $subject }}">{{ $subject }}</span>
                                @if ($log->subject_label)
                                    @php $label = \App\Support\ActivityLabels::field($log->subject_label); @endphp
                                    <span class="block truncate text-ink-500" title="{{ $label }}">{{ $label }}</span>
                                @endif
                            </td>
                            <td class="whitespace-nowrap px-4 py-3 text-xs">
                                @switch($log->action)
                                    @case('created') <span class="badge bg-emerald-50 text-emerald-700">إنشاء</span> @break
                                    @case('updated') <span class="badge bg-amber-50 text-amber-700">تعديل</span> @break
                                    @default <span class="badge bg-rose-50 text-rose-700">حذف</span>
                                @endswitch
                            </td>
                            <td class="px-4 py-3 text-xs">
                                @php
                                    $before = $log->changes['before'] ?? [];
                                    $after = $log->changes['after'] ?? [];
                                @endphp
                                @php
                                    // Three changed fields is what fits one screen line; the
                                    // rest live in the tooltip so a log row stays a row.
                                    $shown = array_slice($after, 0, 3, true);
                                    $rest = count($after) - count($shown);
                                    $full = collect($after)->map(fn ($v, $k) => \App\Support\ActivityLabels::field($k).': '.\App\Support\ActivityLabels::forField($k, $before[$k] ?? null).' → '.\App\Support\ActivityLabels::forField($k, $v))->implode(' | ');
                                @endphp
                                <div class="max-w-64" title="{{ $full }}">
                                    @forelse ($shown as $field => $newValue)
                                        <div class="flex items-center gap-1 truncate">
                                            <span class="text-ink-500">{{ \App\Support\ActivityLabels::field($field) }}</span>
                                            <span class="text-ink-400 line-through" dir="ltr">{{ \App\Support\ActivityLabels::forField($field, $before[$field] ?? null) }}@if (str_ends_with($field, '_minor')) ج.م @endif</span>
                                            <span>→</span>
                                            <span class="truncate text-emerald-700" dir="ltr">{{ \App\Support\ActivityLabels::forField($field, $newValue) }}@if (str_ends_with($field, '_minor')) ج.م @endif</span>
                                        </div>
                                    @empty
                                        <span class="text-ink-500">—</span>
                                    @endforelse
                                    @if ($rest > 0)
                                        <span class="text-ink-500">+{{ $rest }} تغييرات تانية</span>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5">
                                @include('admin.partials.empty', [
                                    'icon' => 'search',
                                    'title' => 'مفيش عمليات مطابقة',
                                    'body' => 'جرّب توسّع المدة أو تشيل الفلاتر.',
                                ])
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </section>

        <div>{{ $logs->links() }}</div>
    </div>
@endsection
