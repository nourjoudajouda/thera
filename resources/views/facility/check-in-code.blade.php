<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('رمز وصول المركز - THERA') }}</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-check-in-code.css') }}">
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main fqr-page">
    <nav class="facility-breadcrumb fqr-screen-only" aria-label="{{ __('مسار الصفحة') }}">
        <a href="{{ route('facility.dashboard') }}">{{ __('الرئيسية') }}</a>
        <span class="material-symbols-outlined">chevron_left</span>
        <a href="{{ route('facility.reception.index') }}">{{ __('الاستقبال والانتظار') }}</a>
        <span class="material-symbols-outlined">chevron_left</span>
        <span>{{ __('رمز وصول المركز') }}</span>
    </nav>

    <section class="fqr-heading fqr-screen-only" aria-labelledby="facility-check-in-code-title">
        <div>
            <p>{{ __('الاستقبال والوصول') }}</p>
            <h1 id="facility-check-in-code-title">{{ __('رمز QR الثابت للمركز') }}</h1>
            <span>{{ __('اطبع الرمز واعرضه في منطقة الاستقبال ليتمكن المريض من تسجيل وصوله من تطبيق THERA.') }}</span>
        </div>
        <button class="facility-primary-button" type="button" onclick="window.print()">
            <span class="material-symbols-outlined">print</span>
            {{ __('طباعة الرمز') }}
        </button>
    </section>

    <section class="fqr-layout">
        <article class="fqr-poster" aria-label="{{ __('ملصق رمز وصول المركز') }}">
            <header>
                <div class="fqr-brand" aria-label="THERA">
                    <img class="fqr-brand-wordmark" src="{{ asset('images/admin/thera-wordmark.png') }}" alt="THERA">
                </div>
                <span>{{ __('تسجيل الوصول الذاتي') }}</span>
            </header>

            <div class="fqr-poster-title">
                <span class="material-symbols-outlined">qr_code_scanner</span>
                <div>
                    <small>{{ __('مرحبًا بك في') }}</small>
                    <h2>{{ $facility->name }}</h2>
                    @if($facility->city || $facility->area)
                        <p>{{ collect([$facility->city, $facility->area])->filter()->join(__('، ')) }}</p>
                    @endif
                </div>
            </div>

            <div class="fqr-code" aria-label="{{ __('رمز QR الخاص بالمركز') }}">
                {!! $svg !!}
            </div>

            <div class="fqr-poster-instruction">
                <strong>{{ __('امسح الرمز من تطبيق THERA') }}</strong>
                <span>{{ __('افتح تطبيق THERA ثم اختر «تسجيل الوصول» ووجّه الكاميرا نحو الرمز.') }}</span>
            </div>

            <footer>
                <span class="material-symbols-outlined">verified_user</span>
                <p>{{ __('يعمل لموعد مؤكد في هذا المركز خلال يوم الموعد فقط، ولا يمنح أولوية فورية للدخول.') }}</p>
            </footer>
        </article>

        <aside class="fqr-help fqr-screen-only">
            <section class="fqr-status-card">
                <div class="fqr-status-icon"><span class="material-symbols-outlined">qr_code_2</span></div>
                <div><small>{{ __('حالة الرمز') }}</small><strong>{{ __('فعال وثابت للمركز') }}</strong><p>{{ __('لا يتغير الرمز عند إعادة الطباعة، ويرتبط بهوية :facility فقط.', ['facility' => $facility->name]) }}</p></div>
                <span class="fqr-status-badge"><i></i>{{ __('جاهز للاستخدام') }}</span>
            </section>

            <section class="fqr-guide-card">
                <header><span class="material-symbols-outlined">format_list_numbered</span><div><h2>{{ __('طريقة الاستخدام') }}</h2><p>{{ __('ثلاث خطوات واضحة للمريض وموظف الاستقبال.') }}</p></div></header>
                <ol>
                    <li><span>1</span><div><strong>{{ __('يعرض المركز الرمز') }}</strong><p>{{ __('اطبع الملصق وضعه في مكان واضح داخل الاستقبال.') }}</p></div></li>
                    <li><span>2</span><div><strong>{{ __('يمسح المريض الرمز') }}</strong><p>{{ __('من تفاصيل موعد اليوم في تطبيق THERA، وليس من كاميرا الهاتف العامة.') }}</p></div></li>
                    <li><span>3</span><div><strong>{{ __('يظهر الوصول في اللوحة') }}</strong><p>{{ __('تظهر حالة الوصول في لوحة الاستقبال وقائمة الانتظار ليتمكن الموظف من متابعة المريض.') }}</p></div></li>
                </ol>
            </section>

            <section class="fqr-security-note">
                <span class="material-symbols-outlined">shield_lock</span>
                <div><strong>{{ __('ضوابط الاستخدام') }}</strong><p>{{ __('الرمز ثابت، لذلك لا تنشره على صفحات عامة. حتى عند تصويره لا يقبل النظام الوصول إلا لمريض يملك موعدًا مؤكدًا في هذا المركز خلال اليوم نفسه.') }}</p></div>
            </section>

            <div class="fqr-actions">
                <a class="facility-secondary-button" href="{{ route('facility.reception.index') }}"><span class="material-symbols-outlined">how_to_reg</span>{{ __('فتح الاستقبال والانتظار') }}</a>
                <a class="facility-secondary-button" href="{{ route('facility.appointments.index') }}"><span class="material-symbols-outlined">calendar_month</span>{{ __('عرض مواعيد اليوم') }}</a>
            </div>
        </aside>
    </section>
</main>
</body>
</html>
