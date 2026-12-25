@extends('install.layout', ['title' => 'كتابة .env'])

@section('content')
    <div class="card">
        <h1>٣. كتابة .env</h1>
        <p class="lead">الملف اتكتب على السيرفر. دي القيم اللي جوّاه دلوقتي (الباسورد والمفتاح مخفيين).</p>

        <div class="alert good">
            اتحفظ في <code>{{ $envPath }}</code>، {{ $keyState }}.
            @if ($writtenAt)
                <div class="hint" style="margin-top:4px">وقت الكتابة: {{ $writtenAt }}</div>
            @endif
        </div>

        @if (($mode ?? 'local') !== 'production')
            <div class="alert warn">
                المتجر اتظبط على <code>APP_ENV=local</code> مش production، والتطبيق بيرفض يقلع في الإنتاج لو:
                <ul class="plain">
                    @foreach ($productionReasons as $reason)
                        <li>{{ $reason }}</li>
                    @endforeach
                </ul>
                عادي دلوقتي: المتجر شغال بالدفع التجريبي، والشراء بيتسجل والأكواد بتتسلم.
                قبل ما تبيع بفلوس حقيقية: ظبط اللي فوق، وغيّر <code>APP_ENV</code> لـ<code>production</code>.
            </div>
        @endif

        <table class="lines">
            <thead>
                <tr><th>المفتاح</th><th>القيمة</th></tr>
            </thead>
            <tbody>
                @foreach ($shown as $key => $value)
                    <tr>
                        <td><code>{{ $key }}</code></td>
                        <td>{{ $value === '' ? '(فاضي)' : $value }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>

        <p class="hint">
            محتاج تغيّر الباسورد أو اسم الداتابيز؟ ارجع خطوة لورا، بس خد بالك إن الخطوة دي هتكتب الملف تاني.
            <code>APP_KEY</code> مش بيتغيّر لو موجود.
        </p>

        <div class="actions">
            <a class="btn btn-primary" href="{{ route('install.migrate') }}">التالي: الميجريشن والكتالوج</a>
            <a class="btn" href="{{ route('install.database') }}">رجوع للداتابيز</a>
        </div>
    </div>
@endsection
