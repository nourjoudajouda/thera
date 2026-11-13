<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>التخصصات والخدمات - THERA</title>
    @include('facility.partials.assets')
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-onboarding-main">
    <nav class="facility-breadcrumb" aria-label="مسار الصفحة">
        <a href="{{ route('facility.dashboard') }}">الرئيسية</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <a href="{{ route('facility.onboarding.profile.edit') }}" data-facility-ajax-link>المنشأة</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>التخصصات والخدمات</strong>
    </nav>

    <section class="facility-onboarding-heading">
        <div>
            <h1>التخصصات والخدمات</h1>
            <p>حدّد تخصصات المركز، ثم أضف الخدمات الطبية وأسعارها ومدتها.</p>
        </div>
        <span class="facility-draft-pill"><span class="material-symbols-outlined">edit_note</span>مسودة قابلة للتعديل</span>
    </section>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="facility-alert facility-alert-error" role="alert">
            <span class="material-symbols-outlined">error</span>
            <div><strong>تعذّر حفظ التغييرات</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        </div>
    @endif

    <section class="facility-panel facility-onboarding-progress" aria-label="مراحل استكمال الملف">
        <div class="facility-onboarding-progress-head">
            <div><strong>تجهيز خدمات المركز</strong><span>أضف تخصصًا واحدًا وخدمة نشطة واحدة على الأقل</span></div>
            <span>الخطوة <b>2</b> من <b>3</b></span>
        </div>
        <div class="facility-onboarding-progress-line is-step-two" aria-hidden="true"><span></span></div>
        <ol class="facility-onboarding-stages">
            <li class="is-complete"><span class="material-symbols-outlined">check</span><strong>البيانات الأساسية</strong></li>
            <li class="is-current" aria-current="step"><span>2</span><strong>التخصصات والخدمات</strong></li>
            <li><span>3</span><strong>وثائق الاعتماد</strong></li>
        </ol>
    </section>

    <div class="facility-services-toolbar">
        <div><strong>محتوى المركز الطبي</strong><span>{{ $facility->specialtyAssignments->count() }} تخصصات · {{ $facility->services->count() }} خدمات</span></div>
        <div>
            <button type="button" class="facility-secondary-button" data-facility-modal-open="specialty-modal"><span class="material-symbols-outlined">add</span>إضافة تخصص</button>
            <button type="button" class="facility-primary-button" data-facility-modal-open="service-modal" @disabled($facility->specialtyAssignments->isEmpty())><span class="material-symbols-outlined">medical_services</span>إضافة خدمة</button>
        </div>
    </div>

    <div class="facility-services-layout">
        <section class="facility-panel facility-specialties-panel">
            <header><div class="facility-panel-title"><h2>تخصصات المركز</h2><p>التخصصات الطبية المتاحة ضمن المركز</p></div><span>{{ $facility->specialtyAssignments->count() }}</span></header>
            <div class="facility-specialty-list">
                @forelse ($facility->specialtyAssignments as $assignment)
                    <article>
                        <span class="facility-specialty-icon material-symbols-outlined">stethoscope</span>
                        <div><strong>{{ $assignment->specialty->name_ar }}</strong><small>{{ $facility->services->where('specialty_id', $assignment->specialty_id)->count() }} خدمات</small></div>
                        <form method="POST" action="{{ route('facility.onboarding.specialties.destroy', $assignment) }}" data-facility-ajax data-facility-confirm="حذف التخصص؟" data-facility-confirm-text="سيُحذف تخصص {{ $assignment->specialty->name_ar }} من مسودة المركز. لن يتم الحذف إذا كانت هناك خدمات مرتبطة به.">
                            @csrf
                            @method('DELETE')
                            <button type="submit" aria-label="حذف {{ $assignment->specialty->name_ar }}"><span class="material-symbols-outlined">delete</span></button>
                        </form>
                    </article>
                @empty
                    <div class="facility-services-empty"><span class="material-symbols-outlined">clinical_notes</span><strong>لم تضف تخصصات بعد</strong><small>ابدأ باختيار تخصص من قائمة ثيرا المعتمدة.</small></div>
                @endforelse
            </div>
        </section>

        <section class="facility-panel facility-services-panel">
            <header><div class="facility-panel-title"><h2>الخدمات الطبية</h2><p>الخدمات والأسعار والمدة التي ستظهر بعد الاعتماد</p></div><span>{{ $facility->services->where('is_active', true)->count() }} نشطة</span></header>
            <div class="facility-table-wrap">
                <table>
                    <thead><tr><th>الخدمة</th><th>التخصص</th><th>السعر</th><th>المدة</th><th>الحالة</th><th>إجراءات</th></tr></thead>
                    <tbody>
                    @forelse ($facility->services as $service)
                        <tr>
                            <td><strong>{{ $service->name }}</strong><small>{{ $service->notes ?: 'بدون ملاحظات' }}</small></td>
                            <td><span class="facility-service-specialty">{{ $service->specialty->name_ar }}</span></td>
                            <td><strong dir="ltr">{{ $service->priceForDisplay() }} {{ $service->currency }}</strong></td>
                            <td>{{ $service->duration_minutes }} دقيقة</td>
                            <td><span class="facility-service-status {{ $service->is_active ? 'is-active' : 'is-inactive' }}">{{ $service->is_active ? 'نشطة' : 'متوقفة' }}</span></td>
                            <td><div class="facility-service-actions">
                                <button type="button" data-service-edit
                                    data-action="{{ route('facility.onboarding.services.update', $service) }}"
                                    data-name="{{ $service->name }}"
                                    data-specialty="{{ $service->specialty_id }}"
                                    data-price="{{ $service->priceForDisplay() }}"
                                    data-duration="{{ $service->duration_minutes }}"
                                    data-notes="{{ $service->notes }}"
                                    data-active="{{ $service->is_active ? '1' : '0' }}"
                                    aria-label="تعديل {{ $service->name }}"><span class="material-symbols-outlined">edit</span></button>
                                <form method="POST" action="{{ route('facility.onboarding.services.status', $service) }}" data-facility-ajax>@csrf @method('PATCH')<button type="submit" aria-label="{{ $service->is_active ? 'إيقاف' : 'تفعيل' }} {{ $service->name }}"><span class="material-symbols-outlined">{{ $service->is_active ? 'pause' : 'play_arrow' }}</span></button></form>
                                <form method="POST" action="{{ route('facility.onboarding.services.destroy', $service) }}" data-facility-ajax data-facility-confirm="حذف الخدمة؟" data-facility-confirm-text="سيتم حذف خدمة {{ $service->name }} نهائيًا من مسودة المركز.">@csrf @method('DELETE')<button type="submit" class="is-danger" aria-label="حذف {{ $service->name }}"><span class="material-symbols-outlined">delete</span></button></form>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="facility-services-empty"><span class="material-symbols-outlined">medical_services</span><strong>لا توجد خدمات طبية بعد</strong><small>أضف تخصصًا أولًا، ثم أنشئ أول خدمة.</small></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div class="facility-onboarding-actions facility-services-footer-actions">
        <a class="facility-secondary-button" href="{{ route('facility.onboarding.profile.edit') }}" data-facility-ajax-link><span class="material-symbols-outlined">arrow_forward</span>السابق</a>
        @if ($canContinue)
            <a class="facility-primary-button" href="{{ route('facility.onboarding.verification.edit') }}" data-facility-ajax-link>التالي: وثائق الاعتماد<span class="material-symbols-outlined">arrow_back</span></a>
        @else
            <span class="facility-onboarding-requirement"><span class="material-symbols-outlined">info</span>المتابعة للوثائق تتطلب تخصصًا وخدمة نشطة واحدة على الأقل.</span>
        @endif
    </div>
</main>

<div id="specialty-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="specialty-modal-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card">
        <header><div><h2 id="specialty-modal-title">إضافة تخصص</h2><p>اختر من قائمة تخصصات ثيرا المعتمدة.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <form method="POST" action="{{ route('facility.onboarding.specialties.store') }}" data-facility-ajax>
            @csrf
            <div class="facility-onboarding-modal-body"><label for="specialty_id">التخصص *</label><select id="specialty_id" name="specialty_id" required><option value="">ابحث واختر التخصص</option>@foreach ($availableSpecialties as $specialty)<option value="{{ $specialty->id }}">{{ $specialty->name_ar }}</option>@endforeach</select></div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>إلغاء</button><button type="submit" class="facility-primary-button">إضافة التخصص</button></footer>
        </form>
    </section>
</div>

<div id="service-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="service-modal-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="service-modal-title">إضافة خدمة طبية</h2><p>أدخل بيانات الخدمة كما ستظهر للمرضى بعد اعتماد المركز.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-service-form" method="POST" action="{{ route('facility.onboarding.services.store') }}" data-store-action="{{ route('facility.onboarding.services.store') }}" data-facility-ajax>
            @csrf
            <input id="facility-service-method" type="hidden" name="_method" value="PUT" disabled>
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div class="facility-form-full"><label for="service-name">اسم الخدمة *</label><input id="service-name" name="name" maxlength="150" required placeholder="مثال: استشارة طب باطني"></div>
                <div><label for="service-specialty">التخصص *</label><select id="service-specialty" name="specialty_id" required><option value="">اختر التخصص</option>@foreach ($facility->specialtyAssignments as $assignment)<option value="{{ $assignment->specialty_id }}">{{ $assignment->specialty->name_ar }}</option>@endforeach</select></div>
                <div><label for="service-duration">المدة *</label><select id="service-duration" name="duration_minutes" required>@for ($minutes = 5; $minutes <= 240; $minutes += 5)<option value="{{ $minutes }}" @selected($minutes === 30)>{{ $minutes }} دقيقة</option>@endfor</select></div>
                <div><label for="service-price">السعر *</label><input id="service-price" name="price" type="number" min="0" max="999999.999" step="0.001" required placeholder="0.000"></div>
                <div><label for="service-currency">العملة *</label><select id="service-currency" name="currency" required><option value="JOD">JOD — دينار أردني</option></select></div>
                <div class="facility-form-full"><label for="service-notes">ملاحظات الخدمة</label><textarea id="service-notes" name="notes" maxlength="280" rows="3" placeholder="تعليمات مختصرة أو وصف للخدمة"></textarea></div>
                <input type="hidden" name="is_active" value="0">
                <label class="facility-service-active facility-form-full"><input id="service-active" type="checkbox" name="is_active" value="1" checked><span>الخدمة نشطة ومتاحة للظهور بعد اعتماد المركز</span></label>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>إلغاء</button><button type="submit" class="facility-primary-button">حفظ الخدمة</button></footer>
        </form>
    </section>
</div>
</body>
</html>
