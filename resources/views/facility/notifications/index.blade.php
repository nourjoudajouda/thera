<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('الإشعارات - THERA') }}</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-notifications.css') }}">
    <link rel="stylesheet" href="{{ asset('css/facility-notification-deliveries.css') }}">
    <script src="{{ asset('js/facility-notifications-page.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main fn-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('مسار الصفحة') }}"><a href="{{ route('facility.dashboard') }}">{{ __('الرئيسية') }}</a><span class="material-symbols-outlined">chevron_left</span><span>{{ __('الإشعارات') }}</span></nav>

    <section class="fn-heading" aria-labelledby="facility-notifications-title">
        <div><p>{{ __('العمل اليومي') }}</p><h1 id="facility-notifications-title">{{ __('مركز الإشعارات') }}</h1><span>{{ __('تابع دعوات الأطباء، تغييرات المواعيد، حركة الاستقبال والمخرجات السريرية من مكان واحد.') }}</span></div>
        <div class="fn-heading-actions">
            @if($facilityUser->canViewFacilityAuditLog() && !app()->isProduction())
                <button class="fn-test-delivery" type="button" data-facility-modal-open="facility-test-delivery"><span class="material-symbols-outlined">send</span>{{ __('إرسال اختبار') }}</button>
            @endif
            @if($counts['unread'] > 0)
                <form method="POST" action="{{ route('facility.shell.notifications.read') }}" data-facility-ajax>
                    @csrf
                    <button class="fn-read-all" type="submit"><span class="material-symbols-outlined">done_all</span>{{ __('تعليم الكل كمقروء') }}</button>
                </form>
            @endif
        </div>
    </section>

    <section class="thera-summary fn-metrics" aria-label="{{ __('ملخص الإشعارات') }}"><div class="table-responsive" tabindex="0"><table class="thera-data-table thera-summary-table"><thead><tr><th scope="col">{{ __('المؤشر') }}</th><th scope="col">{{ __('القيمة') }}</th></tr></thead><tbody>
        @foreach([
            [__('كل الإشعارات'), $counts['all'], 'notifications', 'blue'],
            [__('غير المقروءة'), $counts['unread'], 'mark_email_unread', 'amber'],
            [__('إشعارات اليوم'), $counts['today'], 'today', 'green'],
            [__('التحديثات السريرية'), $counts['clinical'], 'clinical_notes', 'purple'],
        ] as [$label, $count, $icon, $tone])
            <tr><th scope="row">{{ __($label) }}</th><td><div><strong class="font-num">{{ $count }}</strong></div></td></tr>
        @endforeach
    </tbody></table></div></section>

    <section class="fn-panel" aria-labelledby="facility-notifications-list-title">
        <header class="fn-panel-head"><div><h2 id="facility-notifications-list-title">{{ __('سجل الإشعارات') }}</h2><p>{{ __('كل العمليات مرتبة من الأحدث، ولا تظهر بيانات أي مركز آخر.') }}</p></div><span class="fn-count">{{ $notifications->total() }} {{ __('إشعار') }}</span></header>

        <form class="fn-filters" method="GET" action="{{ route('facility.notifications.index') }}" role="search" data-facility-notifications-filters>
            <label class="fn-search"><span class="material-symbols-outlined">search</span><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="{{ __('ابحث باسم المريض أو الطبيب...') }}" aria-label="{{ __('البحث في الإشعارات') }}" autocomplete="off"></label>
            <select name="category" aria-label="{{ __('نوع الإشعار') }}"><option value="">{{ __('كل الأنواع') }}</option>@foreach($categories as $value => $label)<option value="{{ $value }}" @selected(($filters['category'] ?? null) === $value)>{{ __($label) }}</option>@endforeach</select>
            <select name="state" aria-label="{{ __('حالة القراءة') }}"><option value="">{{ __('كل الحالات') }}</option><option value="unread" @selected(($filters['state'] ?? null) === 'unread')>{{ __('غير مقروء') }}</option><option value="read" @selected(($filters['state'] ?? null) === 'read')>{{ __('مقروء') }}</option></select>
            <label class="fn-date"><span>{{ __('من') }}</span><input type="date" name="from" value="{{ $filters['from'] ?? '' }}" aria-label="{{ __('من تاريخ') }}"></label>
            <label class="fn-date"><span>{{ __('إلى') }}</span><input type="date" name="to" value="{{ $filters['to'] ?? '' }}" aria-label="{{ __('إلى تاريخ') }}"></label>
            <button type="button" class="fn-reset" data-facility-notifications-reset title="{{ __('إعادة ضبط الفلاتر') }}" aria-label="{{ __('إعادة ضبط الفلاتر') }}"><span class="material-symbols-outlined">refresh</span></button>
        </form>

        @if($notifications->isEmpty())
            <div class="fn-empty"><span class="material-symbols-outlined">notifications_off</span><strong>{{ __('لا توجد إشعارات مطابقة') }}</strong><p>{{ __('ستظهر هنا تحديثات الأطباء والمواعيد والاستقبال والمستندات السريرية.') }}</p></div>
        @else
            <div class="fn-table-wrap"><table class="fn-table"><thead><tr><th>{{ __('الإشعار') }}</th><th>{{ __('القسم') }}</th><th>{{ __('التاريخ والوقت') }}</th><th>{{ __('الحالة') }}</th><th>{{ __('الإجراء') }}</th></tr></thead><tbody>
                @foreach($notifications as $item)
                    <tr class="{{ $item['read'] ? '' : 'is-unread' }}">
                        <td><div class="fn-notification"><span class="fn-icon fn-{{ $item['tone'] }} material-symbols-outlined">{{ $item['icon'] }}</span><div><strong>{{ $item['title'] }}</strong><p>{{ $item['message'] }}</p></div></div></td>
                        <td><span class="fn-category">{{ $item['category_label'] }}</span></td>
                        <td><time datetime="{{ $item['created_at']->toIso8601String() }}" class="font-num">{{ $item['created_at']->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d') }}</time><small class="font-num">{{ $item['created_at']->setTimezone(config('thera.schedule_timezone'))->format('H:i') }} · {{ $item['time'] }}</small></td>
                        <td><span class="fn-state {{ $item['read'] ? 'is-read' : 'is-new' }}"><span></span>{{ $item['read'] ? __('مقروء') : __('جديد') }}</span></td>
                        <td><div class="fn-actions">
                            <a href="{{ $item['url'] }}" class="fn-open"><span class="material-symbols-outlined">open_in_new</span>{{ __('فتح') }}</a>
                            @unless($item['read'])
                                <form method="POST" action="{{ $item['read_url'] }}" data-facility-ajax>@csrf<button type="submit" title="{{ __('تعليم كمقروء') }}" aria-label="{{ __('تعليم الإشعار كمقروء') }}"><span class="material-symbols-outlined">done</span></button></form>
                            @endunless
                        </div></td>
                    </tr>
                @endforeach
            </tbody></table></div>
            @if($notifications->hasPages())<div class="fn-pagination" data-facility-notifications-pagination>{{ $notifications->onEachSide(1)->links('facility.partials.pagination') }}</div>@endif
        @endif

        <footer class="fn-panel-foot"><span>{{ __('يُحتفظ بالإشعار حتى بعد قراءته للمراجعة التشغيلية.') }}</span><span class="font-num">{{ $notifications->firstItem() ?? 0 }}–{{ $notifications->lastItem() ?? 0 }} / {{ $notifications->total() }}</span></footer>
    </section>

    <section class="fn-panel fn-delivery-panel" aria-labelledby="facility-delivery-log-title">
        <header class="fn-panel-head">
            <div><h2 id="facility-delivery-log-title">{{ __('سجل توصيل الإشعارات') }}</h2><p>{{ __('متابعة القناة والمزوّد وعدد المحاولات ونتيجة الإرسال لكل إشعار مرتبط بالمركز.') }}</p></div>
            <div class="fn-delivery-summary"><span>{{ $deliveryCounts['all'] }} {{ __('إجمالي') }}</span><span class="is-sent">{{ $deliveryCounts['sent'] }} {{ __('ناجح') }}</span><span class="is-failed">{{ $deliveryCounts['failed'] }} {{ __('فاشل') }}</span></div>
        </header>

        <form class="fn-delivery-filters" method="GET" action="{{ route('facility.notifications.index') }}" data-facility-ajax-form>
            @foreach(request()->except(['delivery_channel', 'delivery_status', 'delivery_page', 'page']) as $key => $value)
                @if(is_scalar($value))<input type="hidden" name="{{ $key }}" value="{{ $value }}">@endif
            @endforeach
            <select name="delivery_channel" aria-label="{{ __('قناة التوصيل') }}"><option value="">{{ __('كل القنوات') }}</option><option value="push" @selected(($filters['delivery_channel'] ?? null) === 'push')>Push</option><option value="email" @selected(($filters['delivery_channel'] ?? null) === 'email')>{{ __('البريد الإلكتروني') }}</option><option value="sms" @selected(($filters['delivery_channel'] ?? null) === 'sms')>SMS</option></select>
            <select name="delivery_status" aria-label="{{ __('حالة التوصيل') }}"><option value="">{{ __('كل النتائج') }}</option><option value="sent" @selected(($filters['delivery_status'] ?? null) === 'sent')>{{ __('تم الإرسال') }}</option><option value="failed" @selected(($filters['delivery_status'] ?? null) === 'failed')>{{ __('فشل') }}</option><option value="processing" @selected(($filters['delivery_status'] ?? null) === 'processing')>{{ __('قيد الإرسال') }}</option><option value="pending" @selected(($filters['delivery_status'] ?? null) === 'pending')>{{ __('بانتظار الإرسال') }}</option><option value="skipped" @selected(($filters['delivery_status'] ?? null) === 'skipped')>{{ __('تم التخطي') }}</option></select>
            <button type="submit"><span class="material-symbols-outlined">filter_alt</span>{{ __('تطبيق') }}</button>
        </form>

        @if($deliveries->isEmpty())
            <div class="fn-empty"><span class="material-symbols-outlined">outbox</span><strong>{{ __('لا توجد محاولات توصيل مطابقة') }}</strong><p>{{ __('ستظهر هنا عمليات Push، ثم البريد وSMS عند تفعيل مزوّديهما.') }}</p></div>
        @else
            <div class="fn-table-wrap"><table class="fn-table fn-delivery-table"><thead><tr><th>{{ __('المستلم') }}</th><th>{{ __('القناة والمزوّد') }}</th><th>{{ __('النتيجة') }}</th><th>{{ __('المحاولات') }}</th><th>{{ __('آخر محاولة') }}</th><th>{{ __('التفاصيل') }}</th></tr></thead><tbody>
                @foreach($deliveries as $delivery)
                    <tr>
                        <td><strong>{{ $delivery->recipient_type === 'development_test' ? __($delivery->recipient_label ?? 'مستخدم THERA') : ($delivery->recipient_label ?? $delivery->patientNotification?->patient?->name ?? __('مستخدم THERA')) }}</strong><small>{{ $delivery->recipient_type === 'development_test' ? __('اختبار تطوير') : '#'.$delivery->recipient_id }}</small></td>
                        <td><span class="fn-channel">{{ ['push' => 'Push', 'email' => __('البريد'), 'sms' => 'SMS'][$delivery->channel] ?? $delivery->channel }}</span><small>{{ $delivery->provider }}</small></td>
                        <td><span class="fn-delivery-state is-{{ $delivery->status }}">{{ ['pending' => __('بانتظار الإرسال'), 'processing' => __('قيد الإرسال'), 'sent' => __('تم الإرسال'), 'failed' => __('فشل'), 'skipped' => __('تم التخطي')][$delivery->status] ?? $delivery->status }}</span></td>
                        <td class="font-num">{{ $delivery->attempts }}</td>
                        <td>@if($delivery->attempted_at)<time datetime="{{ $delivery->attempted_at->toIso8601String() }}" class="font-num">{{ $delivery->attempted_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</time>@else<span>—</span>@endif</td>
                        <td><span class="fn-delivery-detail">{{ $delivery->last_error ? __($delivery->last_error) : ($delivery->provider_message_id ? __('رقم المزوّد: ').$delivery->provider_message_id : __('لا توجد ملاحظات')) }}</span></td>
                    </tr>
                @endforeach
            </tbody></table></div>
            @if($deliveries->hasPages())<div class="fn-pagination">{{ $deliveries->onEachSide(1)->links('facility.partials.pagination') }}</div>@endif
        @endif
        <footer class="fn-panel-foot"><span>{{ __('سجل تقني للتوصيل؛ قراءة الإشعار داخل اللوحة حالة منفصلة.') }}</span><span class="font-num">{{ $deliveries->firstItem() ?? 0 }}–{{ $deliveries->lastItem() ?? 0 }} / {{ $deliveries->total() }}</span></footer>
    </section>
</main>

@if($facilityUser->canViewFacilityAuditLog() && !app()->isProduction())
    <div id="facility-test-delivery" class="facility-onboarding-modal fn-test-modal" hidden>
        <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
        <section class="facility-onboarding-modal-card" role="dialog" aria-modal="true" aria-labelledby="facility-test-delivery-title">
            <header><div><h2 id="facility-test-delivery-title">{{ __('إرسال إشعار تجريبي') }}</h2><p>{{ __('اختر القنوات للتحقق من الإعدادات وتسجيل النتيجة في سجل التوصيل.') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('إغلاق') }}"><span class="material-symbols-outlined">close</span></button></header>
            <form method="POST" action="{{ route('facility.notifications.test-deliveries.store') }}" data-facility-ajax>
                @csrf
                <div class="facility-onboarding-modal-body fn-test-channels">
                    <label><input type="checkbox" name="channels[]" value="sms" checked><span class="material-symbols-outlined">sms</span><span><strong>SMS {{ __('تجريبي') }}</strong><small>{{ __('محاكاة آمنة إلى الرقم') }} {{ config('patient.sms.test_recipient') }}</small></span></label>
                    <label><input type="checkbox" name="channels[]" value="email" checked><span class="material-symbols-outlined">mail</span><span><strong>{{ __('البريد الإلكتروني') }}</strong><small>{{ __('إرسال فعلي إلى Mailtrap عبر SMTP الحالي') }}</small></span></label>
                    <label><input type="checkbox" name="channels[]" value="push"><span class="material-symbols-outlined">notifications_active</span><span><strong>Push {{ __('عبر Firebase') }}</strong><small>{{ config('patient.fcm_test_device_token') ? __('سيُرسل إلى جهاز الاختبار المسجل') : __('سيُسجل كمتخطى حتى إضافة رمز جهاز اختبار') }}</small></span></label>
                </div>
                <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('إلغاء') }}</button><button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">send</span>{{ __('إرسال الاختبار') }}</button></footer>
            </form>
        </section>
    </div>
@endif
</body>
</html>
