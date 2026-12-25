@extends('install.layout', ['title' => 'إعدادات المتجر'])

@section('content')
    <div class="card">
        <h1>٦. إعدادات المتجر</h1>
        <p class="lead">الاسم اللي هيظهر للزباين، والعملة الافتراضية، ولوجو لو عندك.</p>

        @if ($message)
            <div class="alert bad">{{ $message }}</div>
        @endif

        <div class="alert warn">
            أول ما تدوس «خلّص التثبيت» الانستولر بيقفل نفسه، ومش هيفتح تاني غير بإيدك (شيل
            <code>storage/app/installed.lock</code>). الكتالوج فيه {{ $products }} منتج جاهز.
        </div>

        <form method="POST" action="{{ route('install.store.save') }}" enctype="multipart/form-data">
            @csrf

            <label for="store_name">اسم المتجر</label>
            <input type="text" name="store_name" id="store_name" value="{{ $form['store_name'] ?? '' }}" required>

            <label for="currency">العملة</label>
            <select name="currency" id="currency">
                @foreach ($currencies as $currency)
                    <option value="{{ $currency->value }}" @selected(($form['currency'] ?? 'EGP') === $currency->value)>
                        {{ $currency->value }}، {{ $currency->symbol() }}
                    </option>
                @endforeach
            </select>
            <div class="hint">دي العملة اللي الأسعار بتتعرض بيها. تقدر تغيّرها بعدين من لوحة الإدارة.</div>

            <label for="support_email">إيميل الدعم (اختياري)</label>
            <input type="email" name="support_email" id="support_email" value="{{ $form['support_email'] ?? '' }}">
            <div class="hint">بيظهر في صفحة التواصل. سيبها فاضية لو مش عايز.</div>

            <label for="logo">اللوجو (اختياري)</label>
            <input type="file" name="logo" id="logo" accept="image/png,image/jpeg,image/webp">
            <div class="hint">PNG أو JPG أو WebP، أقصى حجم ٢ ميجا.</div>

            <div class="actions">
                <button class="btn btn-primary" type="submit">خلّص التثبيت واقفل الانستولر</button>
            </div>
        </form>
    </div>
@endsection
