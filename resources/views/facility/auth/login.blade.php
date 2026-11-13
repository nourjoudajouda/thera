<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>تسجيل الدخول للمركز الطبي - THERA</title>
    @include('facility.partials.assets')
</head>
<body class="facility-auth-body facility-login-body">
<main class="facility-auth-shell facility-auth-shell-login">
    <section class="facility-auth-form-pane">
        <div class="facility-auth-card">
            <div class="facility-auth-tag"><span class="material-symbols-outlined">domain</span>بوابة المركز الطبي</div>
            <h1>مرحبًا بعودتك</h1>
            <p>سجّل الدخول لإدارة أعمال المركز ضمن مساحة مستقلة ومحكومة بالصلاحيات.</p>

            <form id="facility-login-form" class="facility-form" method="POST" action="{{ route('facility.login.store') }}">
                @csrf
                <label for="identity">البريد الإلكتروني أو رقم الهاتف</label>
                <div class="facility-input-wrap">
                    <span class="material-symbols-outlined">alternate_email</span>
                    <input id="identity" name="identity" value="{{ old('identity') }}" autocomplete="username" placeholder="center@example.com أو +962..." class="@error('identity') is-invalid @enderror">
                </div>
                @error('identity')<span class="facility-field-error">{{ $message }}</span>@enderror

                <label for="password">كلمة المرور</label>
                <div class="facility-input-wrap">
                    <span class="material-symbols-outlined">lock</span>
                    <input id="password" name="password" type="password" autocomplete="current-password" placeholder="أدخل كلمة المرور" class="@error('password') is-invalid @enderror">
                    <button class="facility-password-toggle" type="button" data-password-toggle="password" aria-label="إظهار كلمة المرور"><span class="material-symbols-outlined">visibility</span></button>
                </div>
                @error('password')<span class="facility-field-error">{{ $message }}</span>@enderror

                <label class="facility-check-row"><input type="checkbox" name="remember" value="1"><span>تذكرني</span></label>
                <button class="facility-primary-button" type="submit"><span class="material-symbols-outlined">login</span>تسجيل الدخول</button>
            </form>

            <div class="facility-auth-divider"><span>مركز جديد على ثيرا؟</span></div>
            <a id="create-facility-account" class="facility-secondary-button" href="{{ route('facility.register') }}"><span class="material-symbols-outlined">add_business</span>إنشاء حساب مركز طبي</a>
        </div>
    </section>
    <aside class="facility-auth-brand-pane facility-auth-brand-pane-login">
        <span class="facility-auth-orb facility-auth-orb-top" aria-hidden="true"></span>
        <span class="facility-auth-orb facility-auth-orb-bottom" aria-hidden="true"></span>
        <img src="{{ asset('images/doctor/thera-logo.png') }}" alt="THERA" class="facility-auth-logo">
        <div>
            <h2>إدارة المركز من مكان واحد،<br>مع فصل كامل للصلاحيات.</h2>
            <p>المواعيد والاستقبال والأطباء والخدمات والتحصيل ضمن مساحة مركز مستقلة، مرتبطة بمنظومة ثيرا الصحية دون خلط بين اللوحات.</p>
            <div class="facility-auth-features">
                <article><span class="material-symbols-outlined">calendar_month</span><strong>تشغيل يومي منظم</strong><small>مواعيد، وصول، وانتظار في سياق واحد.</small></article>
                <article><span class="material-symbols-outlined">shield_lock</span><strong>صلاحيات معزولة</strong><small>كل مركز يرى بياناته ومساراته فقط.</small></article>
                <article><span class="material-symbols-outlined">stethoscope</span><strong>عضويات الأطباء</strong><small>ربط مهني دون دمج حساب الطبيب بالمركز.</small></article>
                <article><span class="material-symbols-outlined">monitoring</span><strong>متابعة واضحة</strong><small>مؤشرات تشغيلية ومالية قابلة للتدقيق.</small></article>
            </div>
        </div>
        <footer class="facility-auth-brand-footer">
            <span>THERA Connected Healthcare</span>
            <span class="facility-auth-secure-note"><i aria-hidden="true"></i>وصول محكوم بالصلاحيات</span>
        </footer>
    </aside>
</main>
</body>
</html>
