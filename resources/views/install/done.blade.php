@extends('install.layout', ['title' => 'خلص'])

@section('content')
    <div class="card">
        <h1>٧. خلص</h1>

        <div class="alert good">
            المتجر متثبت وشغال. الانستولر <strong>قفل نفسه</strong>، وأي محاولة تفتح <code>/install</code> تاني بترجع 404.
        </div>

        <table class="lines">
            <tbody>
                <tr><th style="width:170px">الموقع</th><td><a class="link" href="{{ $summary['url'] ?? '/' }}">{{ $summary['url'] ?? '' }}</a></td></tr>
                <tr><th>{{ __('admin.settings.store_name') }}</th><td>{{ $summary['store_name'] ?? '' }}</td></tr>
                <tr><th>إيميل الأدمن</th><td>{{ $summary['admin_email'] ?? '' }}</td></tr>
                <tr><th>الداتابيز</th><td>{{ $summary['driver'] ?? '' }}</td></tr>
                <tr><th>{{ __('shop.cart.items') }}</th><td>{{ $summary['products'] ?? 0 }}</td></tr>
                <tr><th>PHP</th><td>{{ $summary['php'] ?? '' }}</td></tr>
                <tr><th>ملف القفل</th><td><code>{{ $lockPath }}</code></td></tr>
            </tbody>
        </table>

        <div class="actions">
            <a class="btn btn-primary" href="{{ url('/') }}">افتح المتجر</a>
            <a class="btn" href="{{ url('/login') }}">دخول الأدمن</a>
            <a class="btn" href="{{ url('/admin') }}">لوحة الإدارة</a>
        </div>

        @if (($mode ?? 'local') !== 'production')
            <h2>قبل ما تبيع بفلوس حقيقية</h2>
            <div class="alert warn">
                المتجر حالياً <code>APP_ENV=local</code>، وده مقصود. التطبيق بيرفض يقلع في production لحد ما:
                <ul class="plain">
                    @foreach ($productionReasons as $reason)
                        <li>{{ $reason }}</li>
                    @endforeach
                </ul>
                الخطوات: من لوحة الإدارة ← المدفوعات ← اختار بوابة (Paymob أو Kashier) وحط مفاتيحها وجرّبها،
                وبعدها غيّر <code>APP_ENV=production</code> في <code>.env</code>. لو حاولت تفتح production
                والدفع لسه تجريبي، الموقع مش هيفتح خالص، وده مقصود.
            </div>
        @endif

        <h2>حاجات تعملها بعد كده</h2>
        <ul class="plain">
            <li>دخل بحساب الأدمن وارفع منتجاتك أو عدّل الأسعار.</li>
            <li>من الإعدادات: فعّل بوابة دفع (Paymob أو Kashier) وحط مفاتيحها.</li>
            <li>لو الموقع ورا Cloudflare، ظبّط <code>TRUSTED_PROXIES</code> في <code>.env</code> على نطاقات Cloudflare.</li>
            <li>خد نسخة احتياطية من الداتابيز قبل ما تبدأ تبيع.</li>
        </ul>

        <p class="hint">
            محتاج تفتح الانستولر تاني (نادر جدًا)؟ امسح <code>{{ $lockPath }}</code> يدوي،
            أو حط <code>INSTALLER_ENABLED=true</code> في <code>.env</code> وبعدها شيله. إعادة التثبيت مش بتمسح داتابيز ولا بتكرر الكتالوج.
        </p>
    </div>
@endsection
