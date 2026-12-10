<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('الطاقم والصلاحيات - THERA') }}</title>
    @include('facility.partials.assets')
    <script src="{{ asset('js/facility-staff.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main facility-staff-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('مسار الصفحة') }}">
        <a href="{{ route('facility.dashboard') }}">{{ __('الرئيسية') }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>{{ __('الطاقم والصلاحيات') }}</strong>
    </nav>

    <section class="facility-doctors-heading facility-team-heading">
        <div>
            <span class="facility-doctors-eyebrow">{{ __('الإدارة والنظام') }}</span>
            <h1>{{ __('طاقم المركز وحسابات الدخول') }}</h1>
            <p>{{ __('أنشئ حسابًا مستقلًا لكل موظف وحدد دوره، ثم اربطه بالأطباء والصلاحيات التي يحتاجها فقط.') }}</p>
        </div>
        <button type="button" class="facility-primary-button" data-facility-user-create data-facility-modal-open="facility-user-modal">
            <span class="material-symbols-outlined">person_add</span>
            {{ __('إضافة موظف') }}
        </button>
    </section>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif

    <section class="facility-doctor-metrics facility-team-metrics" aria-label="{{ __('ملخص طاقم المركز') }}">
        <article class="facility-doctor-metric is-total"><span class="material-symbols-outlined">groups</span><div><strong>{{ $counts['total'] }}</strong><span>{{ __('إجمالي الحسابات') }}</span><small>{{ __('بما فيها حساب المالك') }}</small></div></article>
        <article class="facility-doctor-metric is-active"><span class="material-symbols-outlined">verified_user</span><div><strong>{{ $counts['active'] }}</strong><span>{{ __('حسابات نشطة') }}</span><small>{{ __('يمكنها تسجيل الدخول الآن') }}</small></div></article>
        <article class="facility-doctor-metric is-pending"><span class="material-symbols-outlined">support_agent</span><div><strong>{{ $counts['reception'] }}</strong><span>{{ __('موظفو استقبال') }}</span><small>{{ __('للتشغيل والمواعيد') }}</small></div></article>
        <article class="facility-doctor-metric is-suspended"><span class="material-symbols-outlined">admin_panel_settings</span><div><strong>{{ $counts['administrative'] }}</strong><span>{{ __('أدوار إدارية') }}</span><small>{{ __('مالك ومديرون ومشرفون') }}</small></div></article>
    </section>

    <div class="facility-membership-note facility-team-scope-note" role="note">
        <span class="material-symbols-outlined">shield_lock</span>
        <p><strong>{{ __('الحساب لا يعني وصولًا طبيًا.') }}</strong> {{ __('الدور يحدد مساحة العمل العامة فقط، أما صلاحيات مواعيد كل طبيب فتُمنح بصورة مستقلة من صفحة عضويته وتُسجّل باسم منفذ العملية.') }}</p>
    </div>

    <section class="facility-panel facility-doctors-panel facility-team-panel">
        <header class="facility-doctors-panel-head">
            <div><h2>{{ __('قائمة موظفي المركز') }}</h2><p>{{ __('ابحث عن الموظف أو راجع دوره وحالة حسابه والتخويلات النشطة.') }}</p></div>
            <span><span class="material-symbols-outlined">badge</span><b id="facility-team-visible-count">{{ $counts['total'] }} {{ __('حسابات') }}</b></span>
        </header>

        <div class="facility-doctors-filters" role="search" aria-label="{{ __('البحث وتصفية الموظفين') }}">
            <label class="facility-doctors-search" for="facility-team-search"><span class="material-symbols-outlined" aria-hidden="true">search</span><input id="facility-team-search" type="search" autocomplete="off" placeholder="{{ __('ابحث بالاسم أو البريد أو الهاتف...') }}"></label>
            <select id="facility-team-role-filter" aria-label="{{ __('التصفية حسب الدور') }}">
                <option value="all">{{ __('جميع الأدوار') }}</option>
                @foreach (App\Models\FacilityUser::ROLES as $role => $label)<option value="{{ $role }}">{{ __($label) }}</option>@endforeach
            </select>
            <select id="facility-team-status-filter" aria-label="{{ __('التصفية حسب حالة الحساب') }}"><option value="all">{{ __('جميع الحالات') }}</option><option value="active">{{ __('نشط') }}</option><option value="inactive">{{ __('معطل') }}</option></select>
            <button id="facility-team-reset-filters" class="facility-doctors-reset" type="button" aria-label="{{ __('إعادة ضبط البحث والفلاتر') }}" title="{{ __('إعادة ضبط البحث والفلاتر') }}"><span class="material-symbols-outlined">restart_alt</span></button>
        </div>

        <div class="facility-doctors-table-wrap">
            <table class="facility-doctors-table facility-team-table">
                <thead><tr><th>{{ __('الموظف') }}</th><th>{{ __('الدور') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('تخويلات الأطباء') }}</th><th>{{ __('آخر تحديث') }}</th><th>{{ __('الإجراءات') }}</th></tr></thead>
                <tbody>
                @foreach ($facilityUsers as $staffMember)
                    <tr data-facility-user-record data-search="{{ $staffMember->name }} {{ $staffMember->email }} {{ $staffMember->phone }}" data-role="{{ $staffMember->role }}" data-status="{{ $staffMember->status }}">
                        <td><div class="facility-doctor-identity"><span>{{ mb_substr($staffMember->name, 0, 1) }}</span><div><strong>{{ $staffMember->name }}</strong><small dir="ltr">{{ $staffMember->email }}</small><small dir="ltr">{{ $staffMember->phone }}</small></div></div></td>
                        <td><span class="facility-team-role is-{{ $staffMember->role }}">{{ __(App\Models\FacilityUser::ROLES[$staffMember->role] ?? $staffMember->role) }}</span></td>
                        <td><span class="facility-doctor-status {{ $staffMember->status === 'active' ? 'is-active' : 'is-suspended' }}">{{ $staffMember->status === 'active' ? __('نشط') : __('معطل') }}</span></td>
                        <td><strong>{{ $staffMember->active_doctor_authorizations_count }}</strong><small>{{ __('تخويلات نشطة على الأطباء') }}</small></td>
                        <td><strong>{{ $staffMember->updated_at->locale(app()->getLocale())->diffForHumans() }}</strong><small>{{ $staffMember->latestAccountEvent?->actor?->name ? __('بواسطة ').$staffMember->latestAccountEvent->actor->name : __('حساب أساسي') }}</small></td>
                        <td>
                            @if ($facilityUser->canManageFacilityUser($staffMember))
                                <div class="facility-doctor-actions"><button type="button" data-facility-user-edit data-facility-modal-open="facility-user-modal" data-action="{{ route('facility.staff.update', $staffMember) }}" data-name="{{ $staffMember->name }}" data-email="{{ $staffMember->email }}" data-phone="{{ $staffMember->phone }}" data-role="{{ $staffMember->role }}" data-status="{{ $staffMember->status }}" aria-label="{{ __('تعديل حساب') }} {{ $staffMember->name }}" title="{{ __('تعديل الحساب') }}"><span class="material-symbols-outlined">manage_accounts</span></button></div>
                            @else
                                <span class="facility-team-protected"><span class="material-symbols-outlined">lock</span>{{ $staffMember->is($facilityUser) ? __('حسابك الحالي') : __('حساب محمي') }}</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
                <tr id="facility-team-empty-row" hidden><td colspan="6" class="facility-empty-state"><span class="material-symbols-outlined">person_search</span><strong>{{ __('لا توجد نتائج مطابقة') }}</strong><small>{{ __('جرّب تعديل البحث أو إعادة ضبط الفلاتر.') }}</small></td></tr>
                </tbody>
            </table>
        </div>
        <footer class="facility-membership-panel-footer"><span class="material-symbols-outlined">fact_check</span><p>{{ __('تعطيل الحساب يوقف دخوله فورًا ويلغي تخويلاته النشطة على الأطباء مع الاحتفاظ بسجل العمليات السابقة.') }}</p></footer>
    </section>
</main>

<div id="facility-user-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="facility-user-modal-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="facility-user-modal-title">{{ __('إضافة موظف') }}</h2><p id="facility-user-modal-subtitle">{{ __('أنشئ حساب دخول مستقلًا وحدد دور الموظف داخل المركز.') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('إغلاق') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-user-form" method="POST" action="{{ route('facility.staff.store') }}" data-store-action="{{ route('facility.staff.store') }}" data-facility-ajax>
            @csrf
            <input id="facility-user-method" type="hidden" name="_method" value="PUT" disabled>
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div><label for="facility-user-name">{{ __('اسم الموظف *') }}</label><input id="facility-user-name" name="name" required maxlength="120" autocomplete="name" placeholder="{{ __('الاسم الكامل') }}"></div>
                <div><label for="facility-user-phone">{{ __('رقم الهاتف *') }}</label><input id="facility-user-phone" name="phone" required maxlength="30" inputmode="tel" dir="ltr" autocomplete="tel" placeholder="+962790000000"></div>
                <div class="facility-form-full"><label for="facility-user-email">{{ __('البريد الإلكتروني *') }}</label><input id="facility-user-email" name="email" type="email" required maxlength="255" dir="ltr" autocomplete="email" placeholder="staff@center.com"></div>
                <div><label for="facility-user-role">{{ __('الدور داخل المركز *') }}</label><select id="facility-user-role" name="role" required>@foreach ($assignableRoles as $role => $label)<option value="{{ $role }}">{{ __($label) }}</option>@endforeach</select></div>
                <div><label for="facility-user-status">{{ __('حالة الحساب *') }}</label><select id="facility-user-status" name="status" required><option value="active">{{ __('نشط - يمكنه تسجيل الدخول') }}</option><option value="inactive">{{ __('معطل - لا يمكنه الدخول') }}</option></select></div>
                <div><label for="facility-user-password">{{ __('كلمة المرور') }} <span id="facility-user-password-required">*</span></label><div class="facility-password-field"><input id="facility-user-password" name="password" type="password" minlength="8" autocomplete="new-password" placeholder="8 {{ __('أحرف على الأقل') }}"><button type="button" data-password-toggle="facility-user-password" aria-label="{{ __('إظهار كلمة المرور') }}"><span class="material-symbols-outlined">visibility</span></button></div><small id="facility-user-password-help" class="facility-field-help">{{ __('شاركها مع الموظف بطريقة آمنة.') }}</small></div>
                <div><label for="facility-user-password-confirmation">{{ __('تأكيد كلمة المرور') }} <span id="facility-user-confirmation-required">*</span></label><input id="facility-user-password-confirmation" name="password_confirmation" type="password" minlength="8" autocomplete="new-password" placeholder="{{ __('أعد كتابة كلمة المرور') }}"></div>
                <div class="facility-form-full facility-staff-security-note"><span class="material-symbols-outlined">health_and_safety</span><p><strong>{{ __('فصل الصلاحيات محفوظ') }}</strong> {{ __('إنشاء الحساب لا يمنح وصولًا إلى السجل الطبي ولا إلى طبيب معين تلقائيًا.') }}</p></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('إلغاء') }}</button><button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">save</span>{{ __('حفظ الحساب') }}</button></footer>
        </form>
    </section>
</div>
</body>
</html>
