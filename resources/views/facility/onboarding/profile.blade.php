<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('استكمال ملف المركز الطبي - THERA') }}</title>
    @include('facility.partials.assets')
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-onboarding-main">
    <nav class="facility-breadcrumb" aria-label="{{ __('مسار الصفحة') }}">
        <a href="{{ route('facility.dashboard') }}">{{ __('الرئيسية') }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <span>{{ __('المنشأة') }}</span>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>{{ __('استكمال الملف') }}</strong>
    </nav>

    <section class="facility-onboarding-heading">
        <div>
            <h1>{{ __('استكمال ملف المركز الطبي') }}</h1>
            <p>{{ __('أضف بيانات المنشأة الأساسية لتجهيز ملفها، ثم تابع التخصصات والخدمات ووثائق الاعتماد.') }}</p>
        </div>
        <span class="facility-draft-pill"><span class="material-symbols-outlined">info</span>{{ __('ملف غير مُرسل للمراجعة') }}</span>
    </section>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status">
            <span class="material-symbols-outlined">check_circle</span>
            {{ session('status') }}
        </div>
    @endif

    <section class="facility-panel facility-onboarding-progress" aria-label="{{ __('مراحل استكمال الملف') }}">
        <div class="facility-onboarding-progress-head">
            <div>
                <strong>{{ __('تجهيز بيانات المنشأة') }}</strong>
                <span>{{ __('ابدأ بالمعلومات الأساسية') }}</span>
            </div>
            <span>{{ __('الخطوة') }} <b>1</b> {{ __('من') }} <b>3</b></span>
        </div>
        <div class="facility-onboarding-progress-line" aria-hidden="true"><span></span></div>
        <ol class="facility-onboarding-stages">
            <li class="is-current" aria-current="step"><span>1</span><strong>{{ __('البيانات الأساسية') }}</strong></li>
            <li><span>2</span><strong>{{ __('التخصصات والخدمات') }}</strong></li>
            <li><span>3</span><strong>{{ __('وثائق الاعتماد') }}</strong></li>
        </ol>
    </section>

    <div class="facility-onboarding-layout facility-onboarding-layout-reference">
        <form id="facility-profile-form" class="facility-profile-form facility-onboarding-form" method="POST" action="{{ route('facility.onboarding.profile.update') }}" enctype="multipart/form-data" autocomplete="on" data-facility-ajax>
            @csrf
            @method('PUT')

            <section class="facility-panel facility-onboarding-form-card">
                <header class="facility-form-section-heading">
                    <span class="facility-section-mark"><span class="material-symbols-outlined">domain</span></span>
                    <div>
                        <h2>{{ __('بيانات المنشأة') }}</h2>
                        <p>{{ __('المعلومات التعريفية التي ستظهر في ملف المركز') }}</p>
                    </div>
                </header>

                <div class="facility-form-grid">
                    <div class="facility-form-full facility-logo-field">
                        <div class="facility-logo-preview">@if($facility->logoUrl())<img src="{{ $facility->logoUrl() }}" alt="{{ __('شعار') }} {{ $facility->name }}">@else<span class="material-symbols-outlined">add_photo_alternate</span>@endif</div>
                        <div><label for="logo">{{ __('شعار المنشأة') }}</label><input id="logo" name="logo" type="file" accept="image/jpeg,image/png,image/webp" class="@error('logo') is-invalid @enderror"><small>JPG {{ __('أو PNG أو WEBP، وبحجم أقصى 2 ميجابايت.') }}</small>@error('logo')<span class="facility-field-error">{{ $message }}</span>@enderror</div>
                        <div>
                            <label for="photo">{{ __('صورة مبنى المنشأة') }}</label>
                            @if ($facility->photoUrl())
                                <img src="{{ $facility->photoUrl() }}" alt="{{ __('صورة مبنى المنشأة الحالية') }}" width="120">
                            @endif
                            <input id="photo" name="photo" type="file" accept="image/jpeg,image/png,image/webp" class="@error('photo') is-invalid @enderror">
                            <small>{{ __('JPG أو PNG أو WEBP، وبحجم أقصى 4 ميجابايت.') }}</small>
                            @error('photo')<span class="facility-field-error">{{ $message }}</span>@enderror
                        </div>
                    </div>
                    <div class="facility-form-full">
                        <label for="name">{{ __('اسم المنشأة الرسمي') }} <span aria-hidden="true">*</span></label>
                        <input id="name" name="name" value="{{ old('name', $facility->name) }}" maxlength="110" placeholder="{{ __('مثال: مركز النور الطبي') }}" autocomplete="organization" class="@error('name') is-invalid @enderror">
                        @error('name')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label for="type">{{ __('نوع المنشأة') }} <span aria-hidden="true">*</span></label>
                        <select id="type" name="type" class="@error('type') is-invalid @enderror">
                            <option value="">{{ __('اختر نوع المنشأة') }}</option>
                            <option value="medical_center" @selected(old('type', $facility->type) === 'medical_center')>{{ __('مركز طبي') }}</option>
                            <option value="clinic" @selected(old('type', $facility->type) === 'clinic')>{{ __('عيادة') }}</option>
                        </select>
                        @error('type')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label for="phone">{{ __('هاتف المنشأة') }} <span aria-hidden="true">*</span></label>
                        <input id="phone" name="phone" type="tel" value="{{ old('phone', $facility->phone) }}" dir="ltr" inputmode="tel" maxlength="30" placeholder="+962 7X XXX XXXX" autocomplete="tel" class="@error('phone') is-invalid @enderror">
                        @error('phone')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="facility-form-full">
                        <label for="email">{{ __('البريد الإلكتروني للمنشأة') }}</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $facility->email) }}" dir="ltr" maxlength="255" placeholder="info@example.com" autocomplete="email" class="@error('email') is-invalid @enderror">
                        @error('email')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            </section>

            <section class="facility-panel facility-onboarding-form-card">
                <header class="facility-form-section-heading">
                    <span class="facility-section-mark"><span class="material-symbols-outlined">location_on</span></span>
                    <div>
                        <h2>{{ __('موقع المركز') }}</h2>
                        <p>{{ __('يساعد المرضى على الوصول إلى المنشأة بسهولة') }}</p>
                    </div>
                </header>

                <div class="facility-form-grid">
                    <div>
                        <label for="city">{{ __('المدينة') }} <span aria-hidden="true">*</span></label>
                        <input id="city" name="city" value="{{ old('city', $facility->city) }}" maxlength="80" placeholder="{{ __('مثال: عمّان') }}" autocomplete="address-level2" class="@error('city') is-invalid @enderror">
                        @error('city')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label for="area">{{ __('الحي / المنطقة') }}</label>
                        <input id="area" name="area" value="{{ old('area', $facility->area) }}" maxlength="95" placeholder="{{ __('اسم الحي أو المنطقة') }}" autocomplete="address-level3" class="@error('area') is-invalid @enderror">
                        @error('area')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="facility-form-full">
                        <label for="address">{{ __('العنوان التفصيلي') }} <span aria-hidden="true">*</span></label>
                        <input id="address" name="address" value="{{ old('address', $facility->address) }}" maxlength="220" placeholder="{{ __('اسم الشارع، المبنى، الطابق...') }}" autocomplete="street-address" class="@error('address') is-invalid @enderror">
                        @error('address')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div><label for="latitude">{{ __('خط العرض') }} <span aria-hidden="true">*</span></label><input id="latitude" name="latitude" type="number" step="0.0000001" min="-90" max="90" value="{{ old('latitude', $facility->latitude) }}" dir="ltr" placeholder="31.9539494" class="@error('latitude') is-invalid @enderror">@error('latitude')<span class="facility-field-error">{{ $message }}</span>@enderror</div>
                    <div><label for="longitude">{{ __('خط الطول') }} <span aria-hidden="true">*</span></label><input id="longitude" name="longitude" type="number" step="0.0000001" min="-180" max="180" value="{{ old('longitude', $facility->longitude) }}" dir="ltr" placeholder="35.9106350" class="@error('longitude') is-invalid @enderror">@error('longitude')<span class="facility-field-error">{{ $message }}</span>@enderror</div>
                    <div class="facility-form-full"><label for="location_url">{{ __('رابط الموقع على الخريطة') }}</label><input id="location_url" name="location_url" type="url" value="{{ old('location_url', $facility->location_url) }}" dir="ltr" maxlength="500" placeholder="https://maps.google.com/..." class="@error('location_url') is-invalid @enderror">@error('location_url')<span class="facility-field-error">{{ $message }}</span>@enderror</div>
                </div>
            </section>

            <section class="facility-panel facility-onboarding-form-card">
                <header class="facility-form-section-heading"><span class="facility-section-mark"><span class="material-symbols-outlined">admin_panel_settings</span></span><div><h2>{{ __('المسؤول والتواصل الإداري') }}</h2><p>{{ __('بيانات الشخص المخوّل ووسائل التواصل الخاصة بإدارة المركز') }}</p></div></header>
                <div class="facility-form-grid">
                    <div><label for="responsible_name">{{ __('اسم المسؤول عن المركز') }} <span aria-hidden="true">*</span></label><input id="responsible_name" name="responsible_name" value="{{ old('responsible_name', $facility->responsible_name) }}" maxlength="120" autocomplete="name" class="@error('responsible_name') is-invalid @enderror">@error('responsible_name')<span class="facility-field-error">{{ $message }}</span>@enderror</div>
                    <div><label for="responsible_job_title">{{ __('المسمى الوظيفي') }}</label><input id="responsible_job_title" name="responsible_job_title" value="{{ old('responsible_job_title', $facility->responsible_job_title) }}" maxlength="100" placeholder="{{ __('مثال: المدير الإداري') }}" class="@error('responsible_job_title') is-invalid @enderror">@error('responsible_job_title')<span class="facility-field-error">{{ $message }}</span>@enderror</div>
                    <div><label for="administrative_phone">{{ __('هاتف التواصل الإداري') }} <span aria-hidden="true">*</span></label><input id="administrative_phone" name="administrative_phone" type="tel" value="{{ old('administrative_phone', $facility->administrative_phone) }}" dir="ltr" maxlength="30" autocomplete="tel" placeholder="+962 7X XXX XXXX" class="@error('administrative_phone') is-invalid @enderror">@error('administrative_phone')<span class="facility-field-error">{{ $message }}</span>@enderror</div>
                    <div><label for="administrative_email">{{ __('البريد الإداري') }}</label><input id="administrative_email" name="administrative_email" type="email" value="{{ old('administrative_email', $facility->administrative_email) }}" dir="ltr" maxlength="255" autocomplete="email" placeholder="management@example.com" class="@error('administrative_email') is-invalid @enderror">@error('administrative_email')<span class="facility-field-error">{{ $message }}</span>@enderror</div>
                </div>
            </section>

            <div class="facility-onboarding-actions">
                <button class="facility-secondary-button" type="submit" name="intent" value="draft">
                    <span class="material-symbols-outlined">check</span>{{ __('حفظ مسودة') }}
                </button>
                <button class="facility-primary-button" type="submit" name="intent" value="continue">
                    {{ __('حفظ والمتابعة') }}<span class="material-symbols-outlined">arrow_back</span>
                </button>
            </div>
        </form>

        <aside class="facility-onboarding-aside">
            <section class="facility-panel facility-helper-card">
                <div class="facility-helper-card-heading">
                    <span><span class="material-symbols-outlined">assignment</span></span>
                    <h2>{{ __('ماذا بعد هذه الصفحة؟') }}</h2>
                </div>
                <p>{{ __('استكمال ملف المركز يتم على مراحل واضحة، بدون الحاجة إلى تعبئة كل المعلومات دفعة واحدة.') }}</p>
                <ol>
                    <li class="is-current"><span>1</span><div><strong>{{ __('البيانات الأساسية') }}</strong><small>{{ __('الاسم ووسائل التواصل والعنوان') }}</small></div></li>
                    <li><span>2</span><div><strong>{{ __('التخصصات والخدمات') }}</strong><small>{{ __('تحديد خدمات المركز وتفاصيلها') }}</small></div></li>
                    <li><span>3</span><div><strong>{{ __('وثائق الاعتماد') }}</strong><small>{{ __('إرفاق الوثائق المطلوبة وطلب المراجعة') }}</small></div></li>
                </ol>
                <div class="facility-helper-footer"><span class="material-symbols-outlined">info</span>{{ __('لا يُفعّل المركز للحجوزات قبل استكمال المتطلبات والاعتماد.') }}</div>
            </section>

            <section class="facility-panel facility-support-card">
                <div><span class="material-symbols-outlined">verified</span><strong>{{ __('نفس حساب THERA') }}</strong></div>
                <p>{{ __('بعد الاعتماد، تُدار بيانات المركز والأطباء والمواعيد من لوحة المنشأة، حسب الصلاحيات.') }}</p>
            </section>
        </aside>
    </div>
</main>
</body>
</html>
