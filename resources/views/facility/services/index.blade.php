<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('الخدمات والأسعار - THERA') }}</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-services.css') }}">
    <link rel="stylesheet" href="{{ asset('css/facility-services-layout.css') }}">
    <script src="{{ asset('js/facility-services.js') }}" defer></script>
    <script src="{{ asset('js/facility-doctor-membership.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main fsv-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('مسار الصفحة') }}"><a href="{{ route('facility.dashboard') }}">{{ __('الرئيسية') }}</a><span class="material-symbols-outlined">chevron_left</span><span>{{ __('الخدمات والأسعار') }}</span></nav>

    <section class="fsv-heading" aria-labelledby="facility-services-title">
        <div><p>{{ __('إدارة المركز') }}</p><h1 id="facility-services-title">{{ __('الخدمات والأسعار') }}</h1><span>{{ __('أدر كتالوج المركز، ثم اربط الخدمات بالأطباء بسعر ومدة وتعليمات خاصة بكل عضوية.') }}</span></div>
        @if($canManage)
            <div class="fsv-heading-actions">
                <button type="button" class="fsv-secondary" data-facility-modal-open="doctor-service-create-modal" @disabled($memberships->isEmpty() || $catalogOptions->isEmpty())><span class="material-symbols-outlined">link</span>{{ __('ربط خدمة بطبيب') }}</button>
                <button type="button" class="fsv-primary" data-facility-modal-open="service-modal" @disabled($specialties->isEmpty())><span class="material-symbols-outlined">add</span>{{ __('إضافة خدمة') }}</button>
            </div>
        @endif
    </section>

    <section class="thera-summary fsv-metrics" aria-label="{{ __('ملخص الخدمات') }}"><div class="table-responsive" tabindex="0"><table class="thera-data-table thera-summary-table"><thead><tr><th scope="col">{{ __('المؤشر') }}</th><th scope="col">{{ __('القيمة') }}</th></tr></thead><tbody>
        @foreach([
            [__('خدمات الكتالوج'), $counts['catalog'], 'inventory_2', 'blue'],
            [__('خدمات كتالوج نشطة'), $counts['active_catalog'], 'verified', 'green'],
            [__('روابط خدمات الأطباء'), $counts['doctor_services'], 'stethoscope', 'purple'],
            [__('مفعلة للحجز'), $counts['booking_enabled'], 'event_available', 'amber'],
        ] as [$label, $count, $icon, $tone])
            <tr><th scope="row">{{ __($label) }}</th><td><div><strong class="font-num">{{ $count }}</strong></div></td></tr>
        @endforeach
    </tbody></table></div></section>

    <section class="fsv-panel" aria-labelledby="facility-services-list-title">
        <header class="fsv-panel-head">
            <div><h2 id="facility-services-list-title">{{ __('إدارة قائمة الخدمات') }}</h2><p>{{ __('السعر الموجود في الموعد يُحفظ كنسخة مستقلة ولا يتغير عند تعديل السعر لاحقاً.') }}</p></div>
            <nav class="fsv-tabs" aria-label="{{ __('طريقة عرض الخدمات') }}">
                <a class="{{ $view === 'catalog' ? 'is-active' : '' }}" href="{{ route('facility.services.index', ['view' => 'catalog']) }}" data-facility-ajax-link>{{ __('كتالوج المركز') }} <span class="font-num">{{ $counts['catalog'] }}</span></a>
                <a class="{{ $view === 'doctors' ? 'is-active' : '' }}" href="{{ route('facility.services.index', ['view' => 'doctors']) }}" data-facility-ajax-link>{{ __('أسعار الأطباء') }} <span class="font-num">{{ $counts['doctor_services'] }}</span></a>
            </nav>
        </header>

        <form class="fsv-filters" style="--fsv-filter-columns: {{ $view === 'doctors' ? 'minmax(0,1.5fr) repeat(3,minmax(0,.8fr)) 39px' : 'minmax(0,1.5fr) repeat(2,minmax(0,.8fr)) 39px' }}" method="GET" action="{{ route('facility.services.index') }}" role="search" data-facility-services-filters>
            <input type="hidden" name="view" value="{{ $view }}">
            <label class="fsv-search"><span class="material-symbols-outlined">search</span><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="{{ $view === 'doctors' ? __('ابحث باسم الخدمة أو الطبيب...') : __('ابحث باسم الخدمة...') }}" aria-label="{{ __('البحث في الخدمات') }}" autocomplete="off"></label>
            <select name="specialty_id" aria-label="{{ __('التخصص') }}"><option value="">{{ __('كل التخصصات') }}</option>@foreach($specialties as $specialty)<option value="{{ $specialty->id }}" @selected(($filters['specialty_id'] ?? null) == $specialty->id)>{{ $specialty->nameForLocale() }}</option>@endforeach</select>
            @if($view === 'doctors')
                <select name="doctor_facility_id" aria-label="{{ __('الطبيب') }}"><option value="">{{ __('كل الأطباء') }}</option>@foreach($memberships as $membership)<option value="{{ $membership->id }}" @selected(($filters['doctor_facility_id'] ?? null) == $membership->id)>{{ $membership->doctor->name }}</option>@endforeach</select>
            @endif
            <select name="state" aria-label="{{ __('حالة الخدمة') }}"><option value="">{{ __('كل الحالات') }}</option><option value="active" @selected(($filters['state'] ?? null) === 'active')>{{ __('نشطة') }}</option><option value="inactive" @selected(($filters['state'] ?? null) === 'inactive')>{{ __('متوقفة') }}</option></select>
            <button type="button" class="fsv-reset" data-facility-services-reset title="{{ __('إعادة ضبط الفلاتر') }}" aria-label="{{ __('إعادة ضبط الفلاتر') }}"><span class="material-symbols-outlined">refresh</span></button>
        </form>

        @if($records->isEmpty())
            <div class="fsv-empty"><span class="material-symbols-outlined">medical_services</span><strong>{{ __('لا توجد خدمات مطابقة') }}</strong><p>{{ $view === 'catalog' ? __('أضف خدمة إلى كتالوج المركز لتصبح متاحة للربط بالأطباء.') : __('اربط خدمة من الكتالوج بعضوية طبيب وحدد سعرها ومدتها.') }}</p></div>
        @elseif($view === 'catalog')
            <div class="fsv-table-wrap"><table class="fsv-table"><thead><tr><th>{{ __('الخدمة') }}</th><th>{{ __('التخصص') }}</th><th>{{ __('السعر الافتراضي') }}</th><th>{{ __('المدة') }}</th><th>{{ __('الأطباء المرتبطون') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الإجراء') }}</th></tr></thead><tbody>
            @foreach($records as $service)
                <tr>
                    <td><div class="fsv-service"><span class="material-symbols-outlined">medical_services</span><div><strong>{{ $service->name }}</strong><small>{{ $service->notes ?: __('لا يوجد وصف مختصر') }}</small></div></div></td>
                    <td><span class="fsv-specialty">{{ $service->specialty->nameForLocale() }}</span></td>
                    <td><strong class="font-num" dir="ltr">{{ $service->priceForDisplay() }} {{ $service->currency }}</strong><small class="fsv-cell-note">{{ __('لا يغير الحجوزات السابقة') }}</small></td>
                    <td><strong>{{ $service->duration_minutes }} {{ __('دقيقة') }}</strong></td>
                    <td><strong class="font-num">{{ $service->active_doctor_services_count }} / {{ $service->doctor_services_count }}</strong><small class="fsv-cell-note">{{ __('نشطة / إجمالي') }}</small></td>
                    <td><span class="fsv-status {{ $service->is_active ? 'is-active' : 'is-inactive' }}"><span></span>{{ $service->is_active ? __('نشطة') : __('متوقفة') }}</span></td>
                    <td><div class="fsv-actions">
                        @if($canManage)
                            <button type="button" data-service-edit data-action="{{ route('facility.onboarding.services.update', $service) }}" data-name="{{ $service->name }}" data-specialty="{{ $service->specialty_id }}" data-price="{{ $service->priceForDisplay() }}" data-duration="{{ $service->duration_minutes }}" data-notes="{{ $service->notes }}" data-active="{{ $service->is_active ? '1' : '0' }}" title="{{ __('تعديل الخدمة') }}"><span class="material-symbols-outlined">edit</span></button>
                            <form method="POST" action="{{ route('facility.onboarding.services.status', $service) }}" data-facility-ajax>@csrf @method('PATCH')<input type="hidden" name="return_to" value="services"><button type="submit" class="{{ $service->is_active ? 'is-pause' : 'is-play' }}" title="{{ $service->is_active ? __('إيقاف الخدمة') : __('تفعيل الخدمة') }}"><span class="material-symbols-outlined">{{ $service->is_active ? 'pause' : 'play_arrow' }}</span></button></form>
                        @else
                            <span class="fsv-readonly">{{ __('عرض فقط') }}</span>
                        @endif
                    </div></td>
                </tr>
            @endforeach
            </tbody></table></div>
        @else
            <div class="fsv-table-wrap"><table class="fsv-table"><thead><tr><th>{{ __('الطبيب') }}</th><th>{{ __('الخدمة والتخصص') }}</th><th>{{ __('سعر العضوية') }}</th><th>{{ __('المدة') }}</th><th>{{ __('حالة الحجز') }}</th><th>{{ __('التعليمات') }}</th><th>{{ __('الإجراء') }}</th></tr></thead><tbody>
            @foreach($records as $service)
                @php($bookingEnabled = $service->isBookingEnabled())
                <tr>
                    <td><div class="fsv-doctor"><span>{{ mb_substr($service->doctorFacility->doctor->name, 0, 1) }}</span><div><strong>{{ $service->doctorFacility->doctor->name }}</strong><small>{{ $service->doctorFacility->specialty?->nameForLocale() ?: __('التخصص غير محدد') }}</small></div></div></td>
                    <td><div class="fsv-service-plain"><strong>{{ $service->name }}</strong><small>{{ $service->facilityService?->specialty?->nameForLocale() ?: $service->doctorFacility->specialty?->nameForLocale() ?: __('خدمة مستقلة') }}</small></div></td>
                    <td><strong class="font-num" dir="ltr">{{ $service->priceForInput() }} {{ $service->currency }}</strong><small class="fsv-cell-note">{{ __('سعر خاص بالعضوية') }}</small></td>
                    <td><strong>{{ $service->duration_minutes }} {{ __('دقيقة') }}</strong></td>
                    <td><span class="fsv-status {{ $bookingEnabled ? 'is-active' : 'is-inactive' }}"><span></span>{{ $bookingEnabled ? __('مفعلة للحجز') : ($service->is_active ? __('تحتاج استكمالاً') : __('متوقفة')) }}</span></td>
                    <td><span class="fsv-instructions">{{ $service->instructions ?: __('لا توجد تعليمات') }}</span></td>
                    <td><div class="fsv-actions">
                        @if($canManage)
                            <button type="button" data-doctor-service-edit data-facility-modal-open="doctor-service-edit-modal" data-action="{{ route('facility.doctors.services.update', [$service->doctorFacility, $service]) }}" data-name="{{ $service->name }}" data-price="{{ $service->priceForInput() }}" data-currency="{{ $service->currency }}" data-duration="{{ $service->duration_minutes }}" data-instructions="{{ $service->instructions }}" data-active="{{ $service->is_active ? '1' : '0' }}" title="{{ __('تعديل السعر والمدة') }}"><span class="material-symbols-outlined">edit</span></button>
                        @endif
                        <a href="{{ route('facility.doctors.show', ['doctorFacility' => $service->doctorFacility, 'tab' => 'services']) }}" title="{{ __('فتح عضوية الطبيب') }}"><span class="material-symbols-outlined">open_in_new</span></a>
                    </div></td>
                </tr>
            @endforeach
            </tbody></table></div>
        @endif

        @if($records->hasPages())<div class="fsv-pagination" data-facility-services-pagination>{{ $records->onEachSide(1)->links('facility.partials.pagination') }}</div>@endif
        <footer class="fsv-panel-foot"><span>{{ __('الأسعار المعروضة هي القيم الحالية؛ كل موعد يحتفظ بسعره ومدة الخدمة وقت الحجز.') }}</span><span class="font-num">{{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} / {{ $records->total() }}</span></footer>
    </section>
</main>

@if($canManage)
<div id="service-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="service-modal-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="service-modal-title">{{ __('إضافة خدمة طبية') }}</h2><p>{{ __('أنشئ الخدمة في كتالوج المركز، ثم اربطها بالأطباء المناسبين.') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('إغلاق') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-service-form" method="POST" action="{{ route('facility.onboarding.services.store') }}" data-store-action="{{ route('facility.onboarding.services.store') }}" data-facility-ajax>
            @csrf<input id="facility-service-method" type="hidden" name="_method" value="PUT" disabled><input type="hidden" name="return_to" value="services">
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div class="facility-form-full"><label for="service-name">{{ __('اسم الخدمة *') }}</label><input id="service-name" name="name" maxlength="150" required placeholder="{{ __('مثال: استشارة طب باطني') }}"></div>
                <div><label for="service-specialty">{{ __('التخصص *') }}</label><select id="service-specialty" name="specialty_id" required><option value="">{{ __('اختر التخصص') }}</option>@foreach($specialties as $specialty)<option value="{{ $specialty->id }}">{{ $specialty->nameForLocale() }}</option>@endforeach</select></div>
                <div><label for="service-duration">{{ __('المدة *') }}</label><select id="service-duration" name="duration_minutes" required>@for($minutes=5;$minutes<=240;$minutes+=5)<option value="{{ $minutes }}" @selected($minutes===30)>{{ $minutes }} {{ __('دقيقة') }}</option>@endfor</select></div>
                <div><label for="service-price">{{ __('السعر *') }}</label><input id="service-price" name="price" type="number" min="0" max="999999.999" step="0.001" required placeholder="0.000"></div>
                <div><label for="service-currency">{{ __('العملة *') }}</label><select id="service-currency" name="currency" required><option value="JOD">JOD — {{ __('دينار أردني') }}</option></select></div>
                <div class="facility-form-full"><label for="service-notes">{{ __('وصف أو تعليمات مختصرة') }}</label><textarea id="service-notes" name="notes" maxlength="280" rows="3"></textarea></div>
                <input type="hidden" name="is_active" value="0"><label class="facility-service-active facility-form-full"><input id="service-active" type="checkbox" name="is_active" value="1" checked><span>{{ __('الخدمة نشطة في كتالوج المركز') }}</span></label>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('إلغاء') }}</button><button type="submit" class="facility-primary-button">{{ __('حفظ الخدمة') }}</button></footer>
        </form>
    </section>
</div>

<div id="doctor-service-create-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-service-create-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="doctor-service-create-title">{{ __('ربط خدمة بطبيب') }}</h2><p>{{ __('اختر الطبيب أولاً لتظهر خدمات كتالوج المركز المطابقة لتخصصه.') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('إغلاق') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="doctor-service-create-form" method="POST" action="" data-action-template="{{ route('facility.doctors.services.store', '__MEMBERSHIP__') }}" data-facility-ajax>
            @csrf<input type="hidden" name="return_to" value="services">
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div class="facility-form-full"><label for="doctor-service-membership">{{ __('الطبيب *') }}</label><select id="doctor-service-membership" required><option value="">{{ __('اختر الطبيب') }}</option>@foreach($memberships as $membership)<option value="{{ $membership->id }}" data-specialty="{{ $membership->specialty_id }}" data-can-activate="{{ $membership->membership_status === App\Models\DoctorFacility::STATUS_ACTIVE && $membership->doctor->verification_status === 'verified' && $facility->is_active && $facility->bookings_enabled ? '1' : '0' }}">{{ $membership->doctor->name }} — {{ $membership->specialty?->nameForLocale() ?: __('دون تخصص') }}</option>@endforeach</select></div>
                <div class="facility-form-full"><label for="doctor-service-catalog">{{ __('الخدمة *') }}</label><select id="doctor-service-catalog" name="facility_service_id" required disabled><option value="">{{ __('اختر الخدمة') }}</option>@foreach($catalogOptions as $catalogService)<option value="{{ $catalogService->id }}" data-specialty="{{ $catalogService->specialty_id }}" data-price="{{ $catalogService->priceForDisplay() }}" data-duration="{{ $catalogService->duration_minutes }}" data-currency="{{ $catalogService->currency }}" data-notes="{{ $catalogService->notes }}">{{ $catalogService->name }} — {{ $catalogService->specialty->nameForLocale() }}</option>@endforeach</select></div>
                <div><label for="doctor-service-create-price">{{ __('سعر الطبيب *') }}</label><div class="facility-membership-money"><input id="doctor-service-create-price" name="price" inputmode="decimal" required><span id="doctor-service-create-currency">JOD</span></div></div>
                <div><label for="doctor-service-create-duration">{{ __('مدة الموعد *') }}</label><select id="doctor-service-create-duration" name="duration_minutes" required>@for($minutes=5;$minutes<=240;$minutes+=5)<option value="{{ $minutes }}" @selected($minutes===30)>{{ $minutes }} {{ __('دقيقة') }}</option>@endfor</select></div>
                <div class="facility-form-full"><label for="doctor-service-create-instructions">{{ __('تعليمات الحجز') }}</label><textarea id="doctor-service-create-instructions" name="instructions" rows="3" maxlength="500"></textarea><small id="doctor-service-catalog-note" class="facility-field-help"></small></div>
                <div class="facility-form-full"><input type="hidden" name="is_active" value="0"><label class="facility-service-active"><input id="doctor-service-create-active" type="checkbox" name="is_active" value="1">{{ __('متاحة للحجز عبر THERA') }}</label><small id="doctor-service-activation-note" class="facility-field-help"></small></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('إلغاء') }}</button><button type="submit" class="facility-primary-button">{{ __('حفظ الربط') }}</button></footer>
        </form>
    </section>
</div>

<div id="doctor-service-edit-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-service-edit-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="doctor-service-edit-title">{{ __('تعديل خدمة الطبيب') }}</h2><p id="doctor-service-edit-subtitle">{{ __('تحديث السعر والمدة والحالة.') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('إغلاق') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="doctor-service-edit-form" method="POST" action="" data-facility-ajax>
            @csrf @method('PUT')<input type="hidden" name="return_to" value="services">
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div><label for="doctor-service-edit-price">{{ __('سعر الطبيب *') }}</label><div class="facility-membership-money"><input id="doctor-service-edit-price" name="price" inputmode="decimal" required><span id="doctor-service-edit-currency">JOD</span></div></div>
                <div><label for="doctor-service-edit-duration">{{ __('مدة الموعد *') }}</label><select id="doctor-service-edit-duration" name="duration_minutes" required>@for($minutes=5;$minutes<=240;$minutes+=5)<option value="{{ $minutes }}">{{ $minutes }} {{ __('دقيقة') }}</option>@endfor</select></div>
                <div class="facility-form-full"><label for="doctor-service-edit-instructions">{{ __('تعليمات الحجز') }}</label><textarea id="doctor-service-edit-instructions" name="instructions" rows="3" maxlength="500"></textarea></div>
                <div class="facility-form-full"><input type="hidden" name="is_active" value="0"><label class="facility-service-active"><input id="doctor-service-edit-active" type="checkbox" name="is_active" value="1">{{ __('متاحة للحجز عبر THERA') }}</label></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('إلغاء') }}</button><button type="submit" class="facility-primary-button">{{ __('حفظ التغييرات') }}</button></footer>
        </form>
    </section>
</div>
@endif
</body>
</html>
