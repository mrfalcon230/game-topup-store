@extends('install.layout', ['title' => 'الداتابيز'])

@section('content')
    <div class="card">
        <h1>٢. الداتابيز</h1>
        <p class="lead">
            بيانات الداتابيز اللي عملتها على الاستضافة. زرار «اختبر الاتصال» بيسأل السيرفر نفسه،
            والرد بيرجع من المحرك مش من الانستولر.
        </p>

        @if ($result)
            <div class="alert {{ $result['ok'] ? 'good' : 'bad' }}">
                {{ $result['message'] }}
                @if (! empty($result['detail']))
                    <div class="hint" style="margin-top:6px">رد السيرفر: <code>{{ $result['detail'] }}</code></div>
                @endif
            </div>
        @endif

        <form method="POST" action="{{ route('install.database.save') }}">
            @csrf

            <label for="driver">نوع الداتابيز</label>
            <select name="driver" id="driver">
                @foreach (['mysql' => 'MySQL / MariaDB', 'pgsql' => 'PostgreSQL', 'sqlite' => 'SQLite (ملف على السيرفر)'] as $value => $label)
                    <option value="{{ $value }}" @selected($form['driver'] === $value)>{{ $label }}</option>
                @endforeach
            </select>

            <div id="server-fields">
                <div class="grid">
                    <div>
                        <label for="host">الهوست</label>
                        <input type="text" name="host" id="host" value="{{ $form['host'] ?? 'localhost' }}" autocomplete="off">
                        <div class="hint">غالبًا <code>localhost</code> أو <code>127.0.0.1</code>.</div>
                    </div>
                    <div>
                        <label for="port">البورت</label>
                        <input type="number" name="port" id="port" value="{{ $form['port'] ?? '3306' }}" min="1" max="65535">
                        <div class="hint">MySQL 3306، Postgres 5432.</div>
                    </div>
                </div>

                <label for="username">اسم المستخدم</label>
                <input type="text" name="username" id="username" value="{{ $form['username'] ?? '' }}" autocomplete="off">

                <label for="password">الباسورد</label>
                <input type="password" name="password" id="password" value="" autocomplete="new-password">
                <div class="hint">مش بيتخزن في الجلسة ولا بيتكتب في اللوج. بيتكتب في <code>.env</code> وبس.</div>
            </div>

            <label for="database" id="database-label">اسم الداتابيز</label>
            <input type="text" name="database" id="database" value="{{ $form['database'] ?? '' }}" autocomplete="off">
            <div class="hint" id="database-hint">
                الاسم بالظبط زي ما هو في لوحة الاستضافة، ومش بيتعمل تلقائي.
            </div>
            <div class="hint" id="sqlite-hint" style="display:none">
                مسار كامل لملف SQLite. لو الملف مش موجود، الانستولر بيعمله في الخطوة الجاية.
                الافتراضي: <code>{{ $defaultSqlitePath }}</code>
            </div>

            <div class="actions">
                <button class="btn" type="submit" formaction="{{ route('install.database.test') }}">اختبر الاتصال</button>
                <button class="btn btn-primary" type="submit">التالي: كتابة .env</button>
            </div>
        </form>
    </div>

    <script nonce="{{ request()->attributes->get('csp_nonce') }}">
        (function () {
            var driver = document.getElementById('driver');
            var server = document.getElementById('server-fields');
            var label = document.getElementById('database-label');
            var hint = document.getElementById('database-hint');
            var sqliteHint = document.getElementById('sqlite-hint');
            var database = document.getElementById('database');

            function sync() {
                var sqlite = driver.value === 'sqlite';
                server.style.display = sqlite ? 'none' : 'block';
                label.textContent = sqlite ? 'مسار ملف SQLite' : 'اسم الداتابيز';
                hint.style.display = sqlite ? 'none' : 'block';
                sqliteHint.style.display = sqlite ? 'block' : 'none';
                if (sqlite && database.value === '') { database.value = @json($defaultSqlitePath); }
            }

            driver.addEventListener('change', sync);
            sync();
        })();
    </script>
@endsection
