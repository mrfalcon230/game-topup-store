@extends('install.layout', ['title' => 'الميجريشن والكتالوج'])

@section('content')
    <div class="card">
        <h1>٤. الميجريشن والكتالوج</h1>
        <p class="lead">
            بناء الجداول وتحميل الكتالوج بيتم من الكود نفسه، مش محتاج SSH ولا <code>php artisan</code>.
            العملية تحت قفل، فلو اتفتحت في تابين مش هتتنفذ مرتين.
        </p>

        <table class="lines">
            <tbody>
                <tr><th style="width:140px">الداتابيز</th><td>{{ $db['driver'] ?? '' }}، {{ $db['database'] ?? '' }}</td></tr>
                @if (($db['driver'] ?? '') !== 'sqlite')
                    <tr><th>السيرفر</th><td>{{ $db['host'] ?? '' }}:{{ $db['port'] ?? '' }}</td></tr>
                @endif
            </tbody>
        </table>

        @if ($result === null)
            <div class="alert warn" style="margin-top:16px">
                دي أطول خطوة (بتاخد من ثانية لعشرين حسب السيرفر). سيب الصفحة مفتوحة لحد ما تخلص.
            </div>
            <form method="POST" action="{{ route('install.migrate.run') }}">
                @csrf
                <div class="actions">
                    <button class="btn btn-primary" type="submit">شغّل الميجريشن</button>
                </div>
            </form>
        @elseif ($result['ok'])
            <div class="alert good" style="margin-top:16px">{{ $result['message'] }}</div>
            <pre>{{ $result['output'] }}</pre>
            <div class="actions">
                <a class="btn btn-primary" href="{{ route('install.admin') }}">التالي: حساب الأدمن</a>
            </div>
        @else
            <div class="alert bad" style="margin-top:16px">{{ $result['message'] }}</div>
            @if ($result['output'] !== '')
                <pre>{{ $result['output'] }}</pre>
            @endif
            <form method="POST" action="{{ route('install.migrate.run') }}">
                @csrf
                <div class="actions">
                    <button class="btn btn-primary" type="submit">جرّب تاني</button>
                    <a class="btn" href="{{ route('install.database') }}">رجوع لبيانات الداتابيز</a>
                </div>
            </form>
        @endif
    </div>
@endsection
