<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>إنشاء حساب مركز طبي - THERA</title>
    @include('facility.partials.assets')
</head>
<body class="facility-auth-body">
<main class="facility-auth-shell">
    <section class="facility-auth-form-pane">
        <div class="facility-auth-card facility-auth-card-wide">
            <div class="facility-auth-tag"><span class="material-symbols-outlined">add_business</span>إنشاء حساب مركز طبي</div>
            <h1>ابدأ مساحة المركز</h1>
            <p>أنشئ حساب المالك أولًا، ثم أكمل بيانات المنشأة ووثائق الاعتماد.</p>

            <form id="facility-register-form" class="facility-form" method="POST" action="{{ route('facility.register.store') }}">
                @csrf
                <label for="facility_name">اسم المركز الطبي</label>
                <div class="facility-input-wrap"><span class="material-symbols-outlined">domain</span><input id="facility_name" name="facility_name" value="{{ old('facility_name') }}" autocomplete="organization" placeholder="الاسم كما سيظهر في ملف المركز" class="@error('facility_name') is-invalid @enderror"></div>
                @error('facility_name')<span class="facility-field-error">{{ $message }}</span>@enderror

                <div class="facility-form-grid">
                    <div>
                        <label for="email">البريد الإلكتروني</label>
                        <div class="facility-input-wrap"><span class="material-symbols-outlined">mail</span><input id="email" name="email" type="email" value="{{ old('email') }}" autocomplete="email" placeholder="center@example.com" class="@error('email') is-invalid @enderror"></div>
                        @error('email')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label for="phone">رقم الهاتف</label>
                        <div class="facility-input-wrap"><span class="material-symbols-outlined">phone</span><input id="phone" name="phone" value="{{ old('phone') }}" autocomplete="tel" placeholder="+962..." class="@error('phone') is-invalid @enderror"></div>
                        @error('phone')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label for="password">كلمة المرور</label>
                        <div class="facility-input-wrap"><span class="material-symbols-outlined">lock</span><input id="password" name="password" type="password" autocomplete="new-password" placeholder="8 أحرف على الأقل" class="@error('password') is-invalid @enderror"><button class="facility-password-toggle" type="button" data-password-toggle="password" aria-label="إظهار كلمة المرور"><span class="material-symbols-outlined">visibility</span></button></div>
                        @error('password')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label for="password_confirmation">تأكيد كلمة المرور</label>
                        <div class="facility-input-wrap"><span class="material-symbols-outlined">lock_reset</span><input id="password_confirmation" name="password_confirmation" type="password" autocomplete="new-password" placeholder="أعد إدخال كلمة المرور"><button class="facility-password-toggle" type="button" data-password-toggle="password_confirmation" aria-label="إظهار كلمة المرور"><span class="material-symbols-outlined">visibility</span></button></div>
                    </div>
                </div>

                <label class="facility-check-row"><input type="checkbox" name="terms" value="1" @checked(old('terms'))><span>أوافق على الشروط والأحكام وسياسة الخصوصية.</span></label>
                @error('terms')<span class="facility-field-error">{{ $message }}</span>@enderror
                <button class="facility-primary-button" type="submit"><span class="material-symbols-outlined">add_business</span>إنشاء الحساب</button>
            </form>

            <div class="facility-auth-divider"><span>لديك حساب بالفعل؟</span></div>
            <a class="facility-secondary-button" href="{{ route('facility.login') }}"><span class="material-symbols-outlined">login</span>العودة إلى تسجيل الدخول</a>
        </div>
    </section>
    <aside class="facility-auth-brand-pane">
        <img src="{{ asset('images/doctor/thera-logo.png') }}" alt="THERA" class="facility-auth-logo">
        <div>
            <span class="facility-auth-eyebrow">MEDICAL CENTER WORKSPACE</span>
            <h2>هوية ثيرا موحّدة،<br>ومساحة مركز مستقلة.</h2>
            <p>الحساب الذي تنشئه هنا خاص بالمركز الطبي ولا يفتح لوحة الطبيب أو الإدارة.</p>
            <div class="facility-auth-features">
                <article><span class="material-symbols-outlined">domain</span><strong>ملف منشأة مستقل</strong><small>بيانات واعتماد وحالة تشغيل خاصة بالمركز.</small></article>
                <article><span class="material-symbols-outlined">manage_accounts</span><strong>مالك وصلاحيات</strong><small>حساب مالك اليوم وأدوار الموظفين لاحقًا.</small></article>
                <article><span class="material-symbols-outlined">verified</span><strong>مسار اعتماد واضح</strong><small>ملف، خدمات، وثائق، ثم مراجعة.</small></article>
                <article><span class="material-symbols-outlined">lock</span><strong>فصل آمن</strong><small>Guard وروابط وجلسة مستقلة للمركز.</small></article>
            </div>
        </div>
    </aside>
</main>
</body>
</html>
