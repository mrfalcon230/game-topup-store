@extends('layouts.store')

@section('title', 'تواصل معنا')

@section('content')
    <div class="mx-auto max-w-4xl">
        <h1 class="text-2xl font-bold text-ink-900">تواصل معنا</h1>
        <p class="mt-3 max-w-2xl text-base leading-8 text-ink-700">
            لو عندك مشكلة في كود، أو سؤال قبل الشراء، اكتبلنا هنا. الرسالة بتوصل لفريق المتجر، وبنرد على الإيميل اللي بتكتبه في نفس يوم العمل.
        </p>

        @if (session('status'))
            <div class="mt-6 rounded-xl border border-emerald-200 bg-emerald-50 p-4 text-sm text-emerald-800">
                {{ session('status') }}
            </div>
        @endif

        <div class="mt-8 grid gap-6 md:grid-cols-[1.4fr_1fr]">
            <form method="POST" action="{{ route('pages.contact.store') }}" class="card p-6">
                @csrf

                {{-- A person never fills this one; a bot fills every field it finds. --}}
                <div class="hidden" aria-hidden="true">
                    <label for="website">موقع</label>
                    <input id="website" name="website" type="text" tabindex="-1" autocomplete="off">
                </div>

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="label" for="name">الاسم</label>
                        <input class="input" id="name" name="name" value="{{ old('name', auth()->user()?->name) }}" required>
                        @error('name')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                    <div>
                        <label class="label" for="email">الإيميل</label>
                        <input class="input" id="email" name="email" type="email" dir="ltr" value="{{ old('email', auth()->user()?->email) }}" required>
                        @error('email')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                    </div>
                </div>

                <div class="mt-4">
                    <label class="label" for="order_reference">رقم الأوردر <span class="text-ink-500">(لو المشكلة في طلب)</span></label>
                    <input class="input" id="order_reference" name="order_reference" dir="ltr" placeholder="ORD-XXXXXXXX" value="{{ old('order_reference') }}">
                    @error('order_reference')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>

                <div class="mt-4">
                    <label class="label" for="message">الرسالة</label>
                    <textarea class="input min-h-40" id="message" name="message" required>{{ old('message') }}</textarea>
                    @error('message')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
                </div>

                <button class="btn-primary mt-6">ابعت الرسالة</button>
            </form>

            <aside class="space-y-4">
                <section class="card p-5">
                    <h2 class="text-base font-bold text-ink-900">مواعيد الرد</h2>
                    <p class="mt-2 text-sm leading-7 text-ink-700">من السبت للخميس، من ١٠ الصبح لـ٦ المغرب. الرسايل اللي بتيجي برّه المواعيد بنرد عليها أول يوم عمل.</p>
                </section>
                <section class="card p-5">
                    <h2 class="text-base font-bold text-ink-900">قبل ما تبعت</h2>
                    <p class="mt-2 text-sm leading-7 text-ink-700">لو الكود مش شغال، اكتب رقم الأوردر ووصف الخطأ اللي ظهرلك. ده بيخلّينا نلاقي الحالة على طول.</p>
                </section>
                <section class="card p-5">
                    <h2 class="text-base font-bold text-ink-900">محتاج تفاصيل أكتر؟</h2>
                    <div class="mt-3 flex flex-wrap gap-2 text-sm">
                        <a href="{{ route('pages.faq') }}" class="btn-ghost">الأسئلة الشائعة</a>
                        <a href="{{ route('pages.refunds') }}" class="btn-ghost">سياسة الاسترجاع</a>
                        <a href="{{ route('pages.terms') }}" class="btn-ghost">شروط الاستخدام</a>
                    </div>
                </section>
            </aside>
        </div>
    </div>
@endsection
