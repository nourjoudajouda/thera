<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('تسجيل الدخول للمركز الطبي - THERA') }}</title>
    @include('facility.partials.assets')
</head>
<body class="facility-auth-body facility-login-body">
<main class="facility-auth-shell facility-auth-shell-login">
    <section class="facility-auth-form-pane">
        <div class="facility-auth-card">
            <div class="facility-auth-tag"><span class="material-symbols-outlined">domain</span>{{ __('بوابة المركز الطبي') }}</div>
            <h1>{{ __('مرحبًا بعودتك') }}</h1>
            <p>{{ __('سجّل الدخول لإدارة أعمال المركز ضمن مساحة مستقلة ومحكومة بالصلاحيات.') }}</p>

            <form id="facility-login-form" class="facility-form" method="POST" action="{{ route('facility.login.store') }}">
                @csrf
                <label for="identity">{{ __('البريد الإلكتروني أو رقم الهاتف') }}</label>
                <div class="facility-input-wrap">
                    <span class="material-symbols-outlined">alternate_email</span>
                    <input id="identity" name="identity" value="{{ old('identity') }}" autocomplete="username" placeholder="center@example.com {{ __('أو +962...') }}" class="@error('identity') is-invalid @enderror">
                </div>
                @error('identity')<span class="facility-field-error">{{ $message }}</span>@enderror

                <label for="password">{{ __('كلمة المرور') }}</label>
                <div class="facility-input-wrap">
                    <span class="material-symbols-outlined">lock</span>
                    <input id="password" name="password" type="password" autocomplete="current-password" placeholder="{{ __('أدخل كلمة المرور') }}" class="@error('password') is-invalid @enderror">
                    <button class="facility-password-toggle" type="button" data-password-toggle="password" aria-label="{{ __('إظهار كلمة المرور') }}"><span class="material-symbols-outlined">visibility</span></button>
                </div>
                @error('password')<span class="facility-field-error">{{ $message }}</span>@enderror

                <label class="facility-check-row"><input type="checkbox" name="remember" value="1"><span>{{ __('تذكرني') }}</span></label>
                <button class="facility-primary-button" type="submit"><span class="material-symbols-outlined">login</span>{{ __('تسجيل الدخول') }}</button>
            </form>

            <div class="facility-auth-divider"><span>{{ __('مركز جديد على ثيرا؟') }}</span></div>
            <a id="create-facility-account" class="facility-secondary-button" href="{{ route('facility.register') }}"><span class="material-symbols-outlined">add_business</span>{{ __('إنشاء حساب مركز طبي') }}</a>
        </div>
    </section>
    <aside class="facility-auth-brand-pane facility-auth-brand-pane-login">
        <span class="facility-auth-orb facility-auth-orb-top" aria-hidden="true"></span>
        <span class="facility-auth-orb facility-auth-orb-bottom" aria-hidden="true"></span>
        <img src="{{ asset('images/doctor/thera-logo.png') }}" alt="THERA" class="facility-auth-logo">
        <div>
            <h2>{{ __('إدارة المركز من مكان واحد،') }}<br>{{ __('مع فصل كامل للصلاحيات.') }}</h2>
            <p>{{ __('المواعيد والاستقبال والأطباء والخدمات والتحصيل ضمن مساحة مركز مستقلة، مرتبطة بمنظومة ثيرا الصحية دون خلط بين اللوحات.') }}</p>
            <div class="facility-auth-features">
                <article><span class="material-symbols-outlined">calendar_month</span><strong>{{ __('تشغيل يومي منظم') }}</strong><small>{{ __('مواعيد، وصول، وانتظار في سياق واحد.') }}</small></article>
                <article><span class="material-symbols-outlined">shield_lock</span><strong>{{ __('صلاحيات معزولة') }}</strong><small>{{ __('كل مركز يرى بياناته ومساراته فقط.') }}</small></article>
                <article><span class="material-symbols-outlined">stethoscope</span><strong>{{ __('عضويات الأطباء') }}</strong><small>{{ __('ربط مهني دون دمج حساب الطبيب بالمركز.') }}</small></article>
                <article><span class="material-symbols-outlined">monitoring</span><strong>{{ __('متابعة واضحة') }}</strong><small>{{ __('مؤشرات تشغيلية ومالية قابلة للتدقيق.') }}</small></article>
            </div>
        </div>
        <footer class="facility-auth-brand-footer">
            <span>THERA Connected Healthcare</span>
            <span class="facility-auth-secure-note"><i aria-hidden="true"></i>{{ __('وصول محكوم بالصلاحيات') }}</span>
        </footer>
    </aside>
</main>
</body>
</html>
