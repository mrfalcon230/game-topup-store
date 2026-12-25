@extends('layouts.admin')

@section('title', 'المستخدمين')
@section('heading', 'المستخدمين')
@section('subheading', 'العملاء وصلاحيات الإدارة')

@section('content')
    <form method="GET" class="mb-4 flex gap-2">
        <input class="input w-64" type="search" name="q" value="{{ request('q') }}" placeholder="ابحث بالاسم أو الإيميل">
        <button class="btn-ghost">بحث</button>
    </form>

    <section class="card overflow-hidden overflow-x-auto">
        <table class="w-full text-sm">
            <thead class="bg-ink-50 text-xs text-ink-500">
                <tr>
                    <th class="px-5 py-3 text-start font-medium">الاسم</th>
                    <th class="px-3 py-3 text-start font-medium">الإيميل</th>
                    <th class="px-3 py-3 text-start font-medium">الأوردرات</th>
                    <th class="px-3 py-3 text-start font-medium">الصلاحية</th>
                    <th class="px-5 py-3 text-start font-medium">{{ __('admin.users.col_change') }}</th>
                </tr>
            </thead>
            <tbody>
                @foreach ($users as $user)
                    <tr class="border-t border-ink-100">
                        <td class="px-5 py-3.5 font-medium">{{ $user->name }}</td>
                        <td class="px-3 py-3.5 text-ink-500">{{ $user->email }}</td>
                        <td class="px-3 py-3.5">{{ $user->orders_count }}</td>
                        <td class="px-3 py-3.5">
                            <span class="badge {{ $user->isAdmin() ? 'bg-brand-50 text-brand-700' : 'bg-ink-50 text-ink-700' }}">
                                {{ $user->isAdmin() ? 'إدارة' : 'عميل' }}
                            </span>
                        </td>
                        <td class="px-5 py-3.5">
                            <form method="POST" action="{{ route('admin.users.role', $user) }}" class="flex items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <select name="role" class="input !w-28 !py-1.5 text-xs">
                                    <option value="customer" @selected(! $user->isAdmin())>{{ __('pages.product_page.customer') }}</option>
                                    <option value="admin" @selected($user->isAdmin())>{{ __('admin.users.admin') }}</option>
                                </select>
                                <button class="text-xs text-brand-600 hover:underline">حفظ</button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </section>

    <div class="mt-4">{{ $users->links() }}</div>
@endsection
