<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
    <title>{{ __('الأقسام التشغيلية - THERA') }}</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-operational-departments.css') }}?v={{ filemtime(public_path('css/facility-operational-departments.css')) }}">
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')
<main class="facility-main fod-page">
    <nav class="fod-crumb" aria-label="{{ __('مسار الصفحة') }}"><span>{{ __('إدارة المركز') }}</span><span class="material-symbols-outlined">chevron_left</span><strong>{{ __('الأقسام التشغيلية') }}</strong></nav>
    <p><a href="{{ route('department.login') }}">{{ __('بوابة مدير المختبر والأشعة') }}</a></p>
    <section class="fod-heading"><div><h1>{{ __('الأقسام التشغيلية') }}</h1><p>{{ __('أنشئ حسابًا واحدًا لكل قسم، واضبط بيانات التواصل ومدير الحساب واستقبال الطلبات الداخلية.') }}</p></div><span class="fod-summary">{{ __(':count من 3 أقسام منشأة', ['count' => $departments->count()]) }}</span></section>
    @if(session('status'))<div class="facility-alert facility-alert-success"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>@endif
    @if($errors->any())<div class="facility-alert facility-alert-error"><span class="material-symbols-outlined">error</span><div><strong>{{ __('تعذّر إكمال العملية') }}</strong><ul>@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>@endif

    <section class="fod-panel" aria-labelledby="fod-table-title">
        <header class="fod-panel-head"><div><h2 id="fod-table-title">{{ __('حسابات الأقسام') }}</h2><p>{{ __('كل صف يمثل لوحة مستقلة مرتبطة بهذا المركز، ولا يمكن إنشاء أكثر من حساب واحد من النوع نفسه.') }}</p></div><span class="fod-count">3 {{ __('أقسام') }}</span></header>
        <div class="fod-table-wrap"><table class="fod-table">
            <thead><tr><th>{{ __('القسم') }}</th><th>{{ __('بيانات القسم') }}</th><th>{{ __('مدير الحساب') }}</th><th>{{ __('استقبال الطلبات') }}</th><th>{{ __('حالة الحساب') }}</th><th>{{ __('الإجراء') }}</th></tr></thead>
            <tbody>
            @foreach($types as $type => $label)
                @php
                    $department = $departments->get($type);
                    $icon = ['pharmacy' => 'local_pharmacy', 'laboratory' => 'biotech', 'radiology' => 'radiology'][$type];
                    $tone = ['pharmacy' => 'green', 'laboratory' => 'purple', 'radiology' => 'amber'][$type];
                @endphp
                <tr>
                    <td><div class="fod-identity"><span class="fod-icon is-{{ $tone }} material-symbols-outlined">{{ $icon }}</span><div><strong>{{ __($label) }}</strong><small>{{ $department?->name ?? __('لم يتم إنشاء الحساب') }}</small></div></div></td>
                    <td>@if($department)<div class="fod-data-stack"><strong dir="ltr">{{ $department->phone }}</strong><small dir="ltr">{{ $department->email }}</small></div>@else<span class="fod-muted">—</span>@endif</td>
                    <td>@if($department?->manager)<div class="fod-data-stack"><strong>{{ $department->manager->name }}</strong><small dir="ltr">{{ $department->manager->email }}</small></div>@elseif($department?->invitation)<div class="fod-data-stack"><strong>{{ $department->invitation->name }}</strong><small>{{ __('دعوة') }} {{ $department->invitation->status === 'pending' ? __('بانتظار القبول') : $department->invitation->status }}</small></div>@else<span class="fod-muted">{{ __('غير محدد') }}</span>@endif</td>
                    <td>@if($department)<span class="fod-order-state {{ $department->accepts_internal_orders ? 'is-enabled' : 'is-disabled' }}"><span class="material-symbols-outlined">{{ $department->accepts_internal_orders ? 'check_circle' : 'block' }}</span>{{ $department->accepts_internal_orders ? __('مفعّل') : __('متوقف') }}</span>@else<span class="fod-muted">—</span>@endif</td>
                    <td>@if($department)<span class="fod-status {{ $department->manager ? 'is-active' : 'is-pending' }}"><i></i>{{ $department->manager ? ($department->is_active ? __('نشط') : __('معطل')) : __('بانتظار التفعيل') }}</span>@else<span class="fod-status is-empty"><i></i>{{ __('غير منشأ') }}</span>@endif</td>
                    <td>@if($department)<button class="fod-action is-secondary" type="button" data-facility-modal-open="manage-department-{{ $department->id }}"><span class="material-symbols-outlined">settings</span>{{ __('إدارة') }}</button>@else<button class="fod-action" type="button" data-facility-modal-open="department-{{ $type }}"><span class="material-symbols-outlined">add</span>{{ __('إنشاء الحساب') }}</button>@endif</td>
                </tr>
            @endforeach
            </tbody>
        </table></div>
        <footer class="fod-panel-foot"><span class="material-symbols-outlined">info</span><p>{{ __('مدير القسم يختار كلمة مروره بنفسه من رابط الدعوة، ولا تظهر كلمة المرور لإدارة المركز.') }}</p></footer>
    </section>
</main>

@foreach($types as $type => $label)
@unless($departments->has($type))
<div id="department-{{ $type }}" class="facility-onboarding-modal fod-modal" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2>{{ __('إنشاء حساب') }} {{ __($label) }}</h2><p>{{ __('أدخل بيانات القسم ومديره، وسيُرسل رابط تفعيل آمن إلى بريد المدير.') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('إغلاق') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form method="POST" action="{{ route('facility.operational-departments.store') }}" data-facility-ajax>@csrf<input type="hidden" name="type" value="{{ $type }}">
            <div class="facility-onboarding-modal-body fod-modal-body">
                <section><h3><span class="material-symbols-outlined">domain</span>{{ __('بيانات القسم') }}</h3><div class="fod-form-grid"><label>{{ __('اسم القسم') }}<input name="name" required maxlength="120" placeholder="{{ __('مثال: :department المركز', ['department' => __($label)]) }}"></label><label>{{ __('هاتف القسم') }}<input name="phone" required dir="ltr" placeholder="+962 7X XXX XXXX"></label><label>{{ __('بريد القسم') }}<input name="email" type="email" required dir="ltr" placeholder="department@example.com"></label><label>{{ __('العنوان داخل المركز') }}<input name="address" maxlength="220" placeholder="{{ __('المبنى أو الطابق') }}"></label></div></section>
                <section><h3><span class="material-symbols-outlined">manage_accounts</span>{{ __('مدير الحساب') }}</h3><div class="fod-form-grid"><label>{{ __('اسم المدير') }}<input name="manager_name" required maxlength="120"></label><label>{{ __('بريد المدير') }}<input name="manager_email" type="email" required dir="ltr" placeholder="manager@example.com"></label></div><div class="fod-invite-note"><span class="material-symbols-outlined">lock</span>{{ __('سيحدد المدير كلمة مروره بنفسه من رابط صالح لمدة 72 ساعة.') }}</div></section>
                <label class="fod-switch"><input type="hidden" name="accepts_internal_orders" value="0"><input type="checkbox" name="accepts_internal_orders" value="1" checked><span><strong>{{ __('استقبال طلبات المركز الداخلية') }}</strong><small>{{ __('يمكن تعديل هذه الخاصية لاحقًا من إدارة القسم.') }}</small></span></label>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('إلغاء') }}</button><button class="facility-primary-button" type="submit"><span class="material-symbols-outlined">send</span>{{ __('إنشاء وإرسال الدعوة') }}</button></footer>
        </form>
    </section>
</div>
@endunless
@endforeach
@foreach($departments as $department)
<div id="manage-department-{{ $department->id }}" class="facility-onboarding-modal fod-modal" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2>{{ __('إدارة') }} {{ __($types[$department->type]) }}</h2><p>{{ __('حدّث بيانات القسم وخصائص تشغيله داخل المركز.') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('إغلاق') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form method="POST" action="{{ route('facility.operational-departments.update', $department) }}" data-facility-ajax>@csrf @method('PUT')
            <div class="facility-onboarding-modal-body fod-modal-body">
                <section><h3><span class="material-symbols-outlined">edit</span>{{ __('بيانات القسم') }}</h3><div class="fod-form-grid"><label>{{ __('اسم القسم') }}<input name="name" value="{{ $department->name }}" required maxlength="120"></label><label>{{ __('هاتف القسم') }}<input name="phone" value="{{ $department->phone }}" required dir="ltr"></label><label>{{ __('بريد القسم') }}<input name="email" value="{{ $department->email }}" type="email" required dir="ltr"></label><label>{{ __('العنوان داخل المركز') }}<input name="address" value="{{ $department->address }}" maxlength="220"></label></div></section>
                <section><h3><span class="material-symbols-outlined">tune</span>{{ __('خصائص التشغيل') }}</h3><label class="fod-switch"><input type="hidden" name="is_active" value="0"><input type="checkbox" name="is_active" value="1" @checked($department->is_active)><span><strong>{{ __('تفعيل حساب القسم') }}</strong><small>{{ __('عند التعطيل يتوقف استخدام لوحة القسم واستقبال العمليات الجديدة.') }}</small></span></label><label class="fod-switch"><input type="hidden" name="accepts_internal_orders" value="0"><input type="checkbox" name="accepts_internal_orders" value="1" @checked($department->accepts_internal_orders)><span><strong>{{ __('استقبال طلبات المركز الداخلية') }}</strong><small>{{ __('يشمل الوصفات وطلبات المختبر والأشعة المحولة من أطباء المركز.') }}</small></span></label></section>
                <div class="fod-manager-summary"><span class="material-symbols-outlined">manage_accounts</span><div><strong>{{ __('مدير الحساب') }}</strong><small>{{ $department->manager?->name ?? $department->invitation?->name ?? __('غير محدد') }} · {{ $department->manager?->email ?? $department->invitation?->email ?? '—' }}</small></div><span class="fod-status {{ $department->manager ? 'is-active' : 'is-pending' }}"><i></i>{{ $department->manager ? __('مفعّل') : __('بانتظار التفعيل') }}</span></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('إلغاء') }}</button><button class="facility-primary-button" type="submit"><span class="material-symbols-outlined">save</span>{{ __('حفظ التعديلات') }}</button></footer>
        </form>
    </section>
</div>
@endforeach
</body></html>
