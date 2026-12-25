@extends('install.layout', ['title' => 'فحص المتطلبات'])

@section('content')
    <div class="card">
        <h1>١. فحص المتطلبات</h1>
        <p class="lead">بنشوف السيرفر بيعرف يشغّل المتجر ولا لأ، قبل ما نلمس أي حاجة.</p>

        @if ($report['blockers'] > 0)
            <div class="alert bad">
                فيه {{ $report['blockers'] }} حاجة لازم تتظبط الأول. كل سطر تحت فيه الأمر أو الشاشة اللي بتحله.
            </div>
        @else
            <div class="alert good">
                كل المتطلبات الأساسية متوفرة. تقدر تكمل.
            </div>
        @endif

        @if (! $keyPersisted)
            <div class="alert warn">
                مفتاح التشفير (APP_KEY) مش مكتوب في <code>.env</code> لسه. الانستولر بيولّد واحد أول ما تفتح الصفحة،
                بس لازم ملف <code>.env</code> يكون قابل للكتابة. شوف سطر <code>.env</code> تحت.
            </div>
        @endif

        @foreach ($report['groups'] as $group)
            <h2>{{ $group['title'] }}</h2>
            <table class="lines">
                <thead>
                    <tr>
                        <th style="width:52px">الحالة</th>
                        <th>البند</th>
                        <th>التفاصيل</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($group['rows'] as $row)
                        <tr>
                            <td>
                                @if ($row['ok'])
                                    <span class="badge ok">متوفر</span>
                                @elseif ($row['required'])
                                    <span class="badge no">ناقص</span>
                                @else
                                    <span class="badge warn">!</span>
                                @endif
                            </td>
                            <td>{{ $row['label'] }}</td>
                            <td>
                                {{ $row['value'] }}
                                @if (! $row['ok'] && $row['fix'])
                                    <div class="fix {{ $row['required'] ? '' : 'warn' }}">{{ $row['fix'] }}</div>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @endforeach

        <div class="actions">
            @if ($report['blockers'] === 0)
                <a class="btn btn-primary" href="{{ route('install.database') }}">التالي: الداتابيز</a>
            @else
                <button class="btn btn-primary" disabled>التالي: الداتابيز</button>
                <span class="hint">ظبّط اللي فوق وحدّث الصفحة.</span>
            @endif
        </div>
    </div>
@endsection
