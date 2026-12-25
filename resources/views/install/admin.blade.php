@extends('install.layout', ['title' => 'حساب الأدمن'])

@section('content')
    <div class="card">
        <h1>٥. حساب الأدمن</h1>
        <p class="lead">الحساب ده بيدخل لوحة الإدارة. الباسورد اللي بتكتبه هنا هو اللي هتسجل بيه، مفيش باسورد افتراضي في الكود.</p>

        @if ($message)
            <div class="alert bad">{{ $message }}</div>
        @endif

        @if ($problems !== [])
            <div class="alert bad">
                الباسورد مش قوي كفاية:
                <ul class="plain">
                    @foreach ($problems as $problem)
                        <li>{{ $problem }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="POST" action="{{ route('install.admin.save') }}">
            @csrf

            <label for="name">اسم الأدمن</label>
            <input type="text" name="name" id="name" value="{{ $form['name'] ?? '' }}" autocomplete="name" required>

            <label for="email">الإيميل</label>
            <input type="email" name="email" id="email" value="{{ $form['email'] ?? '' }}" autocomplete="username" required>
            <div class="hint">ده اللي هتدخل بيه. لازم يكون إيميل بتستخدمه فعلًا.</div>

            <label for="password">الباسورد</label>
            <input type="password" name="password" id="password" value="" autocomplete="new-password" required>
            <div class="hint">
                ١٠ حروف على الأقل، فيهم حرف كبير وحرف صغير ورقم ورمز، ومن غير اسمك أو جزء من الإيميل.
                الباسورد مش بيتكتب في اللوج ولا بيرجع في أي رسالة.
            </div>

            <div class="actions">
                <button class="btn btn-primary" type="submit">اعمل الحساب وكمّل</button>
            </div>
        </form>
    </div>
@endsection
