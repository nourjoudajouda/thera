<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('التخصصات والخدمات - THERA') }}</title>
    @include('facility.partials.assets')
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-onboarding-main">
    <nav class="facility-breadcrumb" aria-label="{{ __('مسار الصفحة') }}">
        <a href="{{ route('facility.dashboard') }}">{{ __('الرئيسية') }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <a href="{{ route('facility.onboarding.profile.edit') }}" data-facility-ajax-link>{{ __('المنشأة') }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>{{ __('التخصصات والخدمات') }}</strong>
    </nav>

    <section class="facility-onboarding-heading">
        <div>
            <h1>{{ __('التخصصات والخدمات') }}</h1>
            <p>{{ __('حدّد تخصصات المركز، ثم أضف الخدمات الطبية وأسعارها ومدتها.') }}</p>
        </div>
        <span class="facility-draft-pill"><span class="material-symbols-outlined">edit_note</span>{{ __('مسودة قابلة للتعديل') }}</span>
    </section>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="facility-alert facility-alert-error" role="alert">
            <span class="material-symbols-outlined">error</span>
            <div><strong>{{ __('تعذّر حفظ التغييرات') }}</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        </div>
    @endif

    <section class="facility-panel facility-onboarding-progress" aria-label="{{ __('مراحل استكمال الملف') }}">
        <div class="facility-onboarding-progress-head">
            <div><strong>{{ __('تجهيز خدمات المركز') }}</strong><span>{{ __('أضف تخصصًا واحدًا وخدمة نشطة واحدة على الأقل') }}</span></div>
            <span>{{ __('الخطوة') }} <b>2</b> {{ __('من') }} <b>3</b></span>
        </div>
        <div class="facility-onboarding-progress-line is-step-two" aria-hidden="true"><span></span></div>
        <ol class="facility-onboarding-stages">
            <li class="is-complete"><span class="material-symbols-outlined">check</span><strong>{{ __('البيانات الأساسية') }}</strong></li>
            <li class="is-current" aria-current="step"><span>2</span><strong>{{ __('التخصصات والخدمات') }}</strong></li>
            <li><span>3</span><strong>{{ __('وثائق الاعتماد') }}</strong></li>
        </ol>
    </section>

    <div class="facility-services-toolbar">
        <div><strong>{{ __('محتوى المركز الطبي') }}</strong><span>{{ __(':count تخصصات · :services خدمات', ['count' => $facility->specialtyAssignments->count(), 'services' => $facility->services->count()]) }}</span></div>
        <div>
            <button type="button" class="facility-secondary-button" data-facility-modal-open="specialty-modal"><span class="material-symbols-outlined">add</span>{{ __('إضافة تخصص') }}</button>
            <button type="button" class="facility-primary-button" data-facility-modal-open="service-modal" @disabled($facility->specialtyAssignments->isEmpty())><span class="material-symbols-outlined">medical_services</span>{{ __('إضافة خدمة') }}</button>
        </div>
    </div>

    <div class="facility-services-layout">
        <section class="facility-panel facility-specialties-panel">
            <header><div class="facility-panel-title"><h2>{{ __('تخصصات المركز') }}</h2><p>{{ __('التخصصات الطبية المتاحة ضمن المركز') }}</p></div><span>{{ $facility->specialtyAssignments->count() }}</span></header>
            <div class="facility-specialty-list">
                @forelse ($facility->specialtyAssignments as $assignment)
                    <article>
                        <span class="facility-specialty-icon material-symbols-outlined">stethoscope</span>
                        <div><strong>{{ $assignment->specialty->nameForLocale() }}</strong><small>{{ $facility->services->where('specialty_id', $assignment->specialty_id)->count() }} {{ __('خدمات') }}</small></div>
                        <form method="POST" action="{{ route('facility.onboarding.specialties.destroy', $assignment) }}" data-facility-ajax data-facility-confirm="{{ __('حذف التخصص؟') }}" data-facility-confirm-text="{{ __('سيُحذف تخصص :specialty من مسودة المركز. لن يتم الحذف إذا كانت هناك خدمات مرتبطة به.', ['specialty' => $assignment->specialty->nameForLocale()]) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" aria-label="{{ __('حذف') }} {{ $assignment->specialty->nameForLocale() }}"><span class="material-symbols-outlined">delete</span></button>
                        </form>
                    </article>
                @empty
                    <div class="facility-services-empty"><span class="material-symbols-outlined">clinical_notes</span><strong>{{ __('لم تضف تخصصات بعد') }}</strong><small>{{ __('ابدأ باختيار تخصص من قائمة ثيرا المعتمدة.') }}</small></div>
                @endforelse
            </div>
        </section>

        <section class="facility-panel facility-services-panel">
            <header><div class="facility-panel-title"><h2>{{ __('الخدمات الطبية') }}</h2><p>{{ __('الخدمات والأسعار والمدة التي ستظهر بعد الاعتماد') }}</p></div><span>{{ $facility->services->where('is_active', true)->count() }} {{ __('نشطة') }}</span></header>
            <div class="facility-table-wrap">
                <table>
                    <thead><tr><th>{{ __('الخدمة') }}</th><th>{{ __('التخصص') }}</th><th>{{ __('السعر') }}</th><th>{{ __('المدة') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('إجراءات') }}</th></tr></thead>
                    <tbody>
                    @forelse ($facility->services as $service)
                        <tr>
                            <td><strong>{{ $service->name }}</strong><small>{{ $service->notes ?: __('بدون ملاحظات') }}</small></td>
                            <td><span class="facility-service-specialty">{{ $service->specialty->nameForLocale() }}</span></td>
                            <td><strong dir="ltr">{{ $service->priceForDisplay() }} {{ $service->currency }}</strong></td>
                            <td>{{ $service->duration_minutes }} {{ __('دقيقة') }}</td>
                            <td><span class="facility-service-status {{ $service->is_active ? 'is-active' : 'is-inactive' }}">{{ $service->is_active ? __('نشطة') : __('متوقفة') }}</span></td>
                            <td><div class="facility-service-actions">
                                <button type="button" data-service-edit
                                    data-action="{{ route('facility.onboarding.services.update', $service) }}"
                                    data-name="{{ $service->name }}"
                                    data-specialty="{{ $service->specialty_id }}"
                                    data-price="{{ $service->priceForDisplay() }}"
                                    data-duration="{{ $service->duration_minutes }}"
                                    data-notes="{{ $service->notes }}"
                                    data-active="{{ $service->is_active ? '1' : '0' }}"
                                    aria-label="{{ __('تعديل') }} {{ $service->name }}"><span class="material-symbols-outlined">edit</span></button>
                                <form method="POST" action="{{ route('facility.onboarding.services.status', $service) }}" data-facility-ajax>@csrf @method('PATCH')<button type="submit" aria-label="{{ $service->is_active ? __('إيقاف') : __('تفعيل') }} {{ $service->name }}"><span class="material-symbols-outlined">{{ $service->is_active ? 'pause' : 'play_arrow' }}</span></button></form>
                                <form method="POST" action="{{ route('facility.onboarding.services.destroy', $service) }}" data-facility-ajax data-facility-confirm="{{ __('حذف الخدمة؟') }}" data-facility-confirm-text="{{ __('سيتم حذف خدمة :service نهائيًا من مسودة المركز.', ['service' => $service->name]) }}">@csrf @method('DELETE')<button type="submit" class="is-danger" aria-label="{{ __('حذف') }} {{ $service->name }}"><span class="material-symbols-outlined">delete</span></button></form>
                            </div></td>
                        </tr>
                    @empty
                        <tr><td colspan="6"><div class="facility-services-empty"><span class="material-symbols-outlined">medical_services</span><strong>{{ __('لا توجد خدمات طبية بعد') }}</strong><small>{{ __('أضف تخصصًا أولًا، ثم أنشئ أول خدمة.') }}</small></div></td></tr>
                    @endforelse
                    </tbody>
                </table>
            </div>
        </section>
    </div>

    <div class="facility-onboarding-actions facility-services-footer-actions">
        <a class="facility-secondary-button" href="{{ route('facility.onboarding.profile.edit') }}" data-facility-ajax-link><span class="material-symbols-outlined">arrow_forward</span>{{ __('السابق') }}</a>
        @if ($canContinue)
            <a class="facility-primary-button" href="{{ route('facility.onboarding.verification.edit') }}" data-facility-ajax-link>{{ __('التالي: وثائق الاعتماد') }}<span class="material-symbols-outlined">arrow_back</span></a>
        @else
            <span class="facility-onboarding-requirement"><span class="material-symbols-outlined">info</span>{{ __('المتابعة للوثائق تتطلب تخصصًا وخدمة نشطة واحدة على الأقل.') }}</span>
        @endif
    </div>
</main>

<div id="specialty-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="specialty-modal-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card">
        <header><div><h2 id="specialty-modal-title">{{ __('إضافة تخصص') }}</h2><p>{{ __('اختر من قائمة تخصصات ثيرا المعتمدة.') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('إغلاق') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form method="POST" action="{{ route('facility.onboarding.specialties.store') }}" data-facility-ajax>
            @csrf
            <div class="facility-onboarding-modal-body"><label for="specialty_id">{{ __('التخصص *') }}</label><select id="specialty_id" name="specialty_id" required><option value="">{{ __('ابحث واختر التخصص') }}</option>@foreach ($availableSpecialties as $specialty)<option value="{{ $specialty->id }}">{{ $specialty->nameForLocale() }}</option>@endforeach</select></div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('إلغاء') }}</button><button type="submit" class="facility-primary-button">{{ __('إضافة التخصص') }}</button></footer>
        </form>
    </section>
</div>

<div id="service-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="service-modal-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="service-modal-title">{{ __('إضافة خدمة طبية') }}</h2><p>{{ __('أدخل بيانات الخدمة كما ستظهر للمرضى بعد اعتماد المركز.') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('إغلاق') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-service-form" method="POST" action="{{ route('facility.onboarding.services.store') }}" data-store-action="{{ route('facility.onboarding.services.store') }}" data-facility-ajax>
            @csrf
            <input id="facility-service-method" type="hidden" name="_method" value="PUT" disabled>
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div class="facility-form-full"><label for="service-name">{{ __('اسم الخدمة *') }}</label><input id="service-name" name="name" maxlength="150" required placeholder="{{ __('مثال: استشارة طب باطني') }}"></div>
                <div><label for="service-specialty">{{ __('التخصص *') }}</label><select id="service-specialty" name="specialty_id" required><option value="">{{ __('اختر التخصص') }}</option>@foreach ($facility->specialtyAssignments as $assignment)<option value="{{ $assignment->specialty_id }}">{{ $assignment->specialty->nameForLocale() }}</option>@endforeach</select></div>
                <div><label for="service-duration">{{ __('المدة *') }}</label><select id="service-duration" name="duration_minutes" required>@for ($minutes = 5; $minutes <= 240; $minutes += 5)<option value="{{ $minutes }}" @selected($minutes === 30)>{{ $minutes }} {{ __('دقيقة') }}</option>@endfor</select></div>
                <div><label for="service-price">{{ __('السعر *') }}</label><input id="service-price" name="price" type="number" min="0" max="999999.999" step="0.001" required placeholder="0.000"></div>
                <div><label for="service-currency">{{ __('العملة *') }}</label><select id="service-currency" name="currency" required><option value="JOD">JOD — {{ __('دينار أردني') }}</option></select></div>
                <div class="facility-form-full"><label for="service-notes">{{ __('ملاحظات الخدمة') }}</label><textarea id="service-notes" name="notes" maxlength="280" rows="3" placeholder="{{ __('تعليمات مختصرة أو وصف للخدمة') }}"></textarea></div>
                <input type="hidden" name="is_active" value="0">
                <label class="facility-service-active facility-form-full"><input id="service-active" type="checkbox" name="is_active" value="1" checked><span>{{ __('الخدمة نشطة ومتاحة للظهور بعد اعتماد المركز') }}</span></label>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('إلغاء') }}</button><button type="submit" class="facility-primary-button">{{ __('حفظ الخدمة') }}</button></footer>
        </form>
    </section>
</div>
</body>
</html>
