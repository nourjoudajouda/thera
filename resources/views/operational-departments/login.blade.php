<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width,initial-scale=1">
    <title>دخول المختبر والأشعة - THERA</title>
    @include('facility.partials.assets')
</head>
<body class="facility-login-body">
    <main class="facility-auth-form-pane">
        <section class="facility-auth-card">
            <h1>دخول المختبر والأشعة</h1>
            <p>سجّل الدخول بحساب مدير القسم.</p>
            @if(session('status')) <p role="status">{{ session('status') }}</p> @endif
            @if($errors->any()) <p role="alert">{{ $errors->first() }}</p> @endif
            <form class="facility-auth-form" method="post" action="{{ route('department.login.store') }}">
                @csrf
                <div class="facility-field">
                    <label for="email">البريد الإلكتروني</label>
                    <input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="username" required>
                </div>
                <div class="facility-field">
                    <label for="password">كلمة المرور</label>
                    <input id="password" name="password" type="password" autocomplete="current-password" required>
                </div>
                <button class="facility-primary-button" type="submit">دخول</button>
            </form>
        </section>
    </main>
</body>
</html>
