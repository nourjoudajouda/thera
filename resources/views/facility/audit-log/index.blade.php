<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}" translate="no" class="notranslate">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="google" content="notranslate">
    <title>{{ __('سجل النشاط - THERA') }}</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-audit-log.css') }}?v={{ filemtime(public_path('css/facility-audit-log.css')) }}">
</head>
<body class="facility-workspace-body notranslate">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main fa-page">
    <div class="fa-shell">
        <nav class="fa-crumb" aria-label="{{ __('مسار الصفحة') }}"><span>{{ __('إدارة المركز') }}</span><span class="material-symbols-outlined">chevron_left</span><strong>{{ __('سجل النشاط') }}</strong></nav>

        <header class="fa-heading">
            <div><h1>{{ __('سجل النشاط') }}</h1><p>{{ __('سجل موحّد يوضح من نفّذ الإجراء ووقته والتغييرات التي تمت وسببها.') }}</p></div>
            <span class="fa-total"><strong>{{ $events->total() }}</strong> {{ __('نشاطًا مسجلًا') }}</span>
        </header>

        <form class="fa-filters" method="GET" action="{{ route('facility.audit-log.index') }}" data-facility-ajax-form>
            <label class="fa-search"><span class="material-symbols-outlined">search</span><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" placeholder="{{ __('ابحث بالموظف أو السجل أو السبب...') }}"></label>
            <select name="source" aria-label="{{ __('نوع النشاط') }}"><option value="">{{ __('كل أنواع النشاط') }}</option>@foreach($sources as $source => $label)<option value="{{ $source }}" @selected(($filters['source'] ?? '') === $source)>{{ __($label) }}</option>@endforeach</select>
            <select name="actor_id" aria-label="{{ __('منفذ الإجراء') }}"><option value="">{{ __('كل الموظفين') }}</option>@foreach($actors as $actor)<option value="{{ $actor->id }}" @selected((string) ($filters['actor_id'] ?? '') === (string) $actor->id)>{{ $actor->name }}</option>@endforeach</select>
            <input type="date" name="from" value="{{ $filters['from'] ?? '' }}" aria-label="{{ __('من تاريخ') }}">
            <input type="date" name="to" value="{{ $filters['to'] ?? '' }}" aria-label="{{ __('إلى تاريخ') }}">
            <button class="fa-filter-button" type="submit"><span class="material-symbols-outlined">filter_alt</span>{{ __('تطبيق') }}</button>
            <a class="fa-reset-button" href="{{ route('facility.audit-log.index') }}" data-facility-ajax-link aria-label="{{ __('مسح عوامل التصفية') }}" title="{{ __('مسح عوامل التصفية') }}"><span class="material-symbols-outlined">refresh</span></a>
        </form>

        <section class="fa-panel" aria-labelledby="fa-list-title">
            <div class="fa-panel-head"><div><h2 id="fa-list-title">{{ __('النشاطات المسجلة') }}</h2><p>{{ __('اضغط على «التفاصيل» لمشاهدة القيم السابقة والجديدة.') }}</p></div><span>{{ $events->firstItem() ?? 0 }}–{{ $events->lastItem() ?? 0 }} {{ __('من') }} {{ $events->total() }}</span></div>
            @if($events->isEmpty())
                <div class="fa-empty"><span class="material-symbols-outlined">history</span><strong>{{ __('لا توجد نشاطات مطابقة') }}</strong><p>{{ __('جرّب تغيير عوامل التصفية أو البحث.') }}</p></div>
            @else
                <div class="fa-table-wrap">
                    <table class="fa-table">
                        <thead><tr><th>{{ __('التاريخ والوقت') }}</th><th>{{ __('الإجراء') }}</th><th>{{ __('منفذ الإجراء') }}</th><th>{{ __('السجل المتأثر') }}</th><th>{{ __('السبب') }}</th><th>{{ __('التفاصيل') }}</th></tr></thead>
                        <tbody>
                        @foreach($events as $event)
                            <tr>
                                <td class="fa-date"><strong>{{ $event['occurred_at']->format('Y/m/d') }}</strong><span>{{ $event['occurred_at']->format('H:i') }}</span></td>
                                <td><div class="fa-action-cell"><span class="fa-action-icon material-symbols-outlined">{{ ['appointment' => 'event_note', 'staff_account' => 'manage_accounts', 'doctor_authorization' => 'verified_user', 'document_access' => 'print', 'administrative' => 'admin_panel_settings'][$event['source']] }}</span><div><strong>{{ $event['action_label'] }}</strong><span>{{ $event['source_label'] }}</span></div></div></td>
                                <td><strong>{{ $event['actor_name'] }}</strong>@if($event['actor_role'])<span class="fa-subtext">{{ $event['actor_role'] }}</span>@endif</td>
                                <td><strong>{{ $event['subject_label'] }}</strong>@if($event['subject_reference'] || $event['context_label'])<span class="fa-subtext">{{ collect([$event['subject_reference'], $event['context_label']])->filter()->join(' · ') }}</span>@endif</td>
                                <td><span class="fa-reason {{ $event['reason'] ? '' : 'is-empty' }}">{{ $event['reason'] ?: __('لا يوجد سبب مسجل') }}</span></td>
                                <td><button class="fa-details-button" type="button" data-facility-modal-open="facility-audit-{{ $event['event_key'] }}"><span class="material-symbols-outlined">visibility</span>{{ __('عرض') }}</button></td>
                            </tr>
                        @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
            {{ $events->links('facility.partials.pagination', ['ajax' => false]) }}
        </section>
    </div>
</main>

@foreach($events as $event)
<div id="facility-audit-{{ $event['event_key'] }}" class="facility-onboarding-modal fa-details-modal" role="dialog" aria-modal="true" aria-labelledby="facility-audit-title-{{ $event['event_key'] }}" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="facility-audit-title-{{ $event['event_key'] }}">{{ $event['action_label'] }}</h2><p>{{ $event['source_label'] }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('إغلاق') }}"><span class="material-symbols-outlined">close</span></button></header>
        <div class="facility-onboarding-modal-body">
            <div class="fa-modal-meta"><div><span>{{ __('منفذ الإجراء') }}</span><strong>{{ $event['actor_name'] }}{{ $event['actor_role'] ? ' · '.$event['actor_role'] : '' }}</strong></div><div><span>{{ __('السجل المتأثر') }}</span><strong>{{ $event['subject_label'] }} {{ $event['subject_reference'] }}</strong></div><div><span>{{ __('التاريخ والوقت') }}</span><strong>{{ $event['occurred_at']->format('Y/m/d H:i') }}</strong></div><div><span>{{ __('السبب') }}</span><strong>{{ $event['reason'] ?: __('لا يوجد سبب مسجل') }}</strong></div></div>
            <div class="fa-change-grid">
                <section><h3><span class="material-symbols-outlined">history</span>{{ __('القيمة السابقة') }}</h3>@forelse($event['before'] as $item)<div class="fa-value-row"><span>{{ $item['label'] }}</span><strong>{{ $item['value'] }}</strong></div>@empty<p class="fa-no-values">{{ __('لا توجد قيمة سابقة مسجلة.') }}</p>@endforelse</section>
                <span class="fa-change-arrow material-symbols-outlined">arrow_back</span>
                <section class="is-new"><h3><span class="material-symbols-outlined">update</span>{{ __('القيمة الجديدة') }}</h3>@forelse($event['after'] as $item)<div class="fa-value-row"><span>{{ $item['label'] }}</span><strong>{{ $item['value'] }}</strong></div>@empty<p class="fa-no-values">{{ __('لا توجد قيمة جديدة مسجلة.') }}</p>@endforelse</section>
            </div>
        </div>
        <footer><button class="facility-secondary-button" type="button" data-facility-modal-close>{{ __('إغلاق') }}</button></footer>
    </section>
</div>
@endforeach
</body>
</html>
