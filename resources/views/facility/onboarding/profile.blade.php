<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>استكمال ملف المركز الطبي - THERA</title>
    @include('facility.partials.assets')
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-onboarding-main">
    <nav class="facility-breadcrumb" aria-label="مسار الصفحة">
        <a href="{{ route('facility.dashboard') }}">الرئيسية</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <span>المنشأة</span>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>استكمال الملف</strong>
    </nav>

    <section class="facility-onboarding-heading">
        <div>
            <h1>استكمال ملف المركز الطبي</h1>
            <p>أضف بيانات المنشأة الأساسية لتجهيز ملفها، ثم تابع التخصصات والخدمات ووثائق الاعتماد.</p>
        </div>
        <span class="facility-draft-pill"><span class="material-symbols-outlined">info</span>ملف غير مُرسل للمراجعة</span>
    </section>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status">
            <span class="material-symbols-outlined">check_circle</span>
            {{ session('status') }}
        </div>
    @endif

    <section class="facility-panel facility-onboarding-progress" aria-label="مراحل استكمال الملف">
        <div class="facility-onboarding-progress-head">
            <div>
                <strong>تجهيز بيانات المنشأة</strong>
                <span>ابدأ بالمعلومات الأساسية</span>
            </div>
            <span>الخطوة <b>1</b> من <b>3</b></span>
        </div>
        <div class="facility-onboarding-progress-line" aria-hidden="true"><span></span></div>
        <ol class="facility-onboarding-stages">
            <li class="is-current" aria-current="step"><span>1</span><strong>البيانات الأساسية</strong></li>
            <li><span>2</span><strong>التخصصات والخدمات</strong></li>
            <li><span>3</span><strong>وثائق الاعتماد</strong></li>
        </ol>
    </section>

    <div class="facility-onboarding-layout facility-onboarding-layout-reference">
        <form id="facility-profile-form" class="facility-profile-form facility-onboarding-form" method="POST" action="{{ route('facility.onboarding.profile.update') }}" autocomplete="on" data-facility-ajax>
            @csrf
            @method('PUT')

            <section class="facility-panel facility-onboarding-form-card">
                <header class="facility-form-section-heading">
                    <span class="facility-section-mark"><span class="material-symbols-outlined">domain</span></span>
                    <div>
                        <h2>بيانات المنشأة</h2>
                        <p>المعلومات التعريفية التي ستظهر في ملف المركز</p>
                    </div>
                </header>

                <div class="facility-form-grid">
                    <div class="facility-form-full">
                        <label for="name">اسم المنشأة الرسمي <span aria-hidden="true">*</span></label>
                        <input id="name" name="name" value="{{ old('name', $facility->name) }}" maxlength="110" placeholder="مثال: مركز النور الطبي" autocomplete="organization" class="@error('name') is-invalid @enderror">
                        @error('name')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label for="type">نوع المنشأة <span aria-hidden="true">*</span></label>
                        <select id="type" name="type" class="@error('type') is-invalid @enderror">
                            <option value="">اختر نوع المنشأة</option>
                            <option value="medical_center" @selected(old('type', $facility->type) === 'medical_center')>مركز طبي</option>
                            <option value="clinic" @selected(old('type', $facility->type) === 'clinic')>عيادة</option>
                        </select>
                        @error('type')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label for="phone">هاتف المنشأة <span aria-hidden="true">*</span></label>
                        <input id="phone" name="phone" type="tel" value="{{ old('phone', $facility->phone) }}" dir="ltr" inputmode="tel" maxlength="30" placeholder="+962 7X XXX XXXX" autocomplete="tel" class="@error('phone') is-invalid @enderror">
                        @error('phone')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="facility-form-full">
                        <label for="email">البريد الإلكتروني للمنشأة</label>
                        <input id="email" name="email" type="email" value="{{ old('email', $facility->email) }}" dir="ltr" maxlength="255" placeholder="info@example.com" autocomplete="email" class="@error('email') is-invalid @enderror">
                        @error('email')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            </section>

            <section class="facility-panel facility-onboarding-form-card">
                <header class="facility-form-section-heading">
                    <span class="facility-section-mark"><span class="material-symbols-outlined">location_on</span></span>
                    <div>
                        <h2>موقع المركز</h2>
                        <p>يساعد المرضى على الوصول إلى المنشأة بسهولة</p>
                    </div>
                </header>

                <div class="facility-form-grid">
                    <div>
                        <label for="city">المدينة <span aria-hidden="true">*</span></label>
                        <input id="city" name="city" value="{{ old('city', $facility->city) }}" maxlength="80" placeholder="مثال: عمّان" autocomplete="address-level2" class="@error('city') is-invalid @enderror">
                        @error('city')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div>
                        <label for="area">الحي / المنطقة</label>
                        <input id="area" name="area" value="{{ old('area', $facility->area) }}" maxlength="95" placeholder="اسم الحي أو المنطقة" autocomplete="address-level3" class="@error('area') is-invalid @enderror">
                        @error('area')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                    <div class="facility-form-full">
                        <label for="address">العنوان التفصيلي <span aria-hidden="true">*</span></label>
                        <input id="address" name="address" value="{{ old('address', $facility->address) }}" maxlength="220" placeholder="اسم الشارع، المبنى، الطابق..." autocomplete="street-address" class="@error('address') is-invalid @enderror">
                        @error('address')<span class="facility-field-error">{{ $message }}</span>@enderror
                    </div>
                </div>
            </section>

            <div class="facility-onboarding-actions">
                <button class="facility-secondary-button" type="submit" name="intent" value="draft">
                    <span class="material-symbols-outlined">check</span>حفظ مسودة
                </button>
                <button class="facility-primary-button" type="submit" name="intent" value="continue">
                    حفظ والمتابعة<span class="material-symbols-outlined">arrow_back</span>
                </button>
            </div>
        </form>

        <aside class="facility-onboarding-aside">
            <section class="facility-panel facility-helper-card">
                <div class="facility-helper-card-heading">
                    <span><span class="material-symbols-outlined">assignment</span></span>
                    <h2>ماذا بعد هذه الصفحة؟</h2>
                </div>
                <p>استكمال ملف المركز يتم على مراحل واضحة، بدون الحاجة إلى تعبئة كل المعلومات دفعة واحدة.</p>
                <ol>
                    <li class="is-current"><span>1</span><div><strong>البيانات الأساسية</strong><small>الاسم ووسائل التواصل والعنوان</small></div></li>
                    <li><span>2</span><div><strong>التخصصات والخدمات</strong><small>تحديد خدمات المركز وتفاصيلها</small></div></li>
                    <li><span>3</span><div><strong>وثائق الاعتماد</strong><small>إرفاق الوثائق المطلوبة وطلب المراجعة</small></div></li>
                </ol>
                <div class="facility-helper-footer"><span class="material-symbols-outlined">info</span>لا يُفعّل المركز للحجوزات قبل استكمال المتطلبات والاعتماد.</div>
            </section>

            <section class="facility-panel facility-support-card">
                <div><span class="material-symbols-outlined">verified</span><strong>نفس حساب THERA</strong></div>
                <p>بعد الاعتماد، تُدار بيانات المركز والأطباء والمواعيد من لوحة المنشأة، حسب الصلاحيات.</p>
            </section>
        </aside>
    </div>
</main>
</body>
</html>
