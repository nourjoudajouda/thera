<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('التحصيل والمستحقات - THERA') }}</title>
    @include('facility.partials.assets')
    <link rel="stylesheet" href="{{ asset('css/facility-collections.css') }}">
    <script src="{{ asset('js/facility-collections.js') }}" defer></script>
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

<main class="facility-main fcl-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('مسار الصفحة') }}"><a href="{{ route('facility.dashboard') }}">{{ __('الرئيسية') }}</a><span class="material-symbols-outlined">chevron_left</span><span>{{ __('التحصيل والمستحقات') }}</span></nav>

    <section class="fcl-heading" aria-labelledby="facility-collections-title">
        <div><p>{{ __('إدارة المركز') }}</p><h1 id="facility-collections-title">{{ __('التحصيل والمستحقات') }}</h1><span>{{ __('تابع قيمة خدمات المرضى، المحصل داخل المركز والمبالغ المتبقية، مع سجل مستقل لكل دفعة.') }}</span></div>
        <div class="fcl-period"><span class="material-symbols-outlined">date_range</span><div><small>{{ __('الفترة المعروضة') }}</small><strong class="font-num">{{ $from->format('Y/m/d') }}{{ $from->isSameDay($to) ? '' : ' — '.$to->format('Y/m/d') }}</strong></div></div>
    </section>

    <aside class="fcl-guidance"><span class="material-symbols-outlined">account_balance</span><div><strong>{{ __('فصل المسارات المالية') }}</strong><p>{{ __('هذه الشاشة تسجل تحصيلًا يدويًا داخل المركز بعد استلامه فعليًا. لا تنفذ دفعًا إلكترونيًا، ولا تحسب عمولة أو تسوية للطبيب تلقائيًا.') }}</p></div></aside>

    @php
        $metricDefinitions = [
            ['total', __('قيمة الخدمات'), 'receipt_long', 'blue'],
            ['paid', __('صافي المحصل'), 'payments', 'green'],
            ['remaining', __('المتبقي للتحصيل'), 'pending_actions', 'amber'],
        ];
    @endphp
    <section class="thera-summary fcl-metrics" aria-label="{{ __('ملخص التحصيل') }}"><div class="table-responsive" tabindex="0"><table class="thera-data-table thera-summary-table"><thead><tr><th scope="col">{{ __('المؤشر') }}</th><th scope="col">{{ __('القيمة') }}</th></tr></thead><tbody>
        @foreach($metricDefinitions as [$key, $label, $icon, $tone])
            <tr><th scope="row">{{ __($label) }}</th><td><div>@forelse($totals as $currency => $values)<strong class="font-num">{{ App\Models\DoctorAppointment::formatMoney($values[$key], $currency) }} <i>{{ $currency }}</i></strong>@empty<strong>—</strong>@endforelse</div></td></tr>
        @endforeach
        <tr><th scope="row">{{ __('مواعيد بمبلغ متبقٍ') }}</th><td><div><strong class="font-num">{{ $openCount }}</strong><em>{{ __('تحتاج متابعة تحصيل') }}</em></div></td></tr>
    </tbody></table></div></section>

    <section class="fcl-panel" aria-labelledby="facility-collections-list-title">
        <header class="fcl-panel-head"><div><h2 id="facility-collections-list-title">{{ __('سجل تحصيل المواعيد') }}</h2><p>{{ __('لا تُجمع العملات المختلفة معًا، ولا تُحذف القيود السابقة عند التصحيح.') }}</p></div><span class="fcl-count"><b class="font-num">{{ $appointments->total() }}</b> {{ __('موعد') }}</span></header>

        <form class="fcl-filters" method="GET" action="{{ route('facility.collections.index') }}" role="search" data-facility-collections-filters>
            <label class="fcl-search"><span class="material-symbols-outlined">search</span><input type="search" name="search" value="{{ $filters['search'] ?? '' }}" maxlength="100" placeholder="{{ __('المريض، الهاتف، الطبيب أو رقم الموعد...') }}" aria-label="{{ __('البحث في التحصيل') }}" autocomplete="off"></label>
            <select name="doctor_facility_id" aria-label="{{ __('الطبيب') }}"><option value="">{{ __('كل الأطباء') }}</option>@foreach($doctorOptions as $membership)<option value="{{ $membership->id }}" @selected(($filters['doctor_facility_id'] ?? null) == $membership->id)>{{ $membership->doctor->name }}</option>@endforeach</select>
            <select name="payment_status" aria-label="{{ __('حالة التحصيل') }}"><option value="">{{ __('كل حالات التحصيل') }}</option><option value="open" @selected(($filters['payment_status'] ?? null) === 'open')>{{ __('به مبلغ متبقٍ') }}</option><option value="settled" @selected(($filters['payment_status'] ?? null) === 'settled')>{{ __('مسدد بالكامل') }}</option></select>
            <label class="fcl-date"><span>{{ __('من') }}</span><input type="date" name="from" value="{{ $from->toDateString() }}" aria-label="{{ __('من تاريخ') }}"></label>
            <label class="fcl-date"><span>{{ __('إلى') }}</span><input type="date" name="to" value="{{ $to->toDateString() }}" aria-label="{{ __('إلى تاريخ') }}"></label>
            <button type="button" class="fcl-reset" data-facility-collections-reset title="{{ __('إعادة ضبط الفلاتر') }}" aria-label="{{ __('إعادة ضبط الفلاتر') }}"><span class="material-symbols-outlined">refresh</span></button>
        </form>

        <div class="fcl-quick-periods"><span>{{ __('عرض سريع:') }}</span><a href="{{ route('facility.collections.index') }}" data-facility-ajax-link>{{ __('اليوم') }}</a><a href="{{ route('facility.collections.index', ['from' => $today->startOfWeek()->toDateString(), 'to' => $today->endOfWeek()->toDateString()]) }}" data-facility-ajax-link>{{ __('هذا الأسبوع') }}</a><a href="{{ route('facility.collections.index', ['from' => $today->startOfMonth()->toDateString(), 'to' => $today->endOfMonth()->toDateString()]) }}" data-facility-ajax-link>{{ __('هذا الشهر') }}</a></div>

        @if($appointments->isEmpty())
            <div class="fcl-empty"><span class="material-symbols-outlined">payments</span><strong>{{ __('لا توجد مواعيد مالية مطابقة') }}</strong><p>{{ __('غيّر الفترة أو الفلاتر لعرض التحصيلات والمبالغ المتبقية.') }}</p></div>
        @else
            <div class="fcl-table-wrap"><table class="fcl-table"><thead><tr><th>{{ __('المريض / الموعد') }}</th><th>{{ __('الطبيب والخدمة') }}</th><th>{{ __('قيمة الخدمة') }}</th><th>{{ __('المحصل') }}</th><th>{{ __('المتبقي') }}</th><th>{{ __('حالة التحصيل') }}</th><th>{{ __('حالة الموعد') }}</th><th>{{ __('الإجراء') }}</th></tr></thead><tbody>
            @foreach($appointments as $appointment)
                @php
                    $paymentStatus = $appointment->paymentStatus();
                    $appointmentLabels = App\Models\DoctorAppointment::STATUSES;
                    $canCollectAppointment = in_array($appointment->status, ['confirmed', 'completed'], true) && $appointment->remainingMinor() > 0;
                @endphp
                <tr>
                    <td><div class="fcl-patient"><span>{{ mb_substr($appointment->patient_name, 0, 1) }}</span><div><strong>{{ $appointment->patient_name }}</strong><small class="font-num">#{{ $appointment->id }} · {{ $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</small></div></div></td>
                    <td><strong>{{ $appointment->doctor->name }}</strong><small class="fcl-cell-note">{{ $appointment->service_name }}</small></td>
                    <td><strong class="font-num fcl-money">{{ $appointment->priceForDisplay() }} {{ $appointment->currency }}</strong></td>
                    <td><strong class="font-num fcl-money is-paid">{{ App\Models\DoctorAppointment::formatMoney($appointment->paidMinor(), $appointment->currency) }} {{ $appointment->currency }}</strong></td>
                    <td><strong class="font-num fcl-money {{ $appointment->remainingMinor() > 0 ? 'is-due' : '' }}">{{ in_array($appointment->status, ['confirmed', 'completed'], true) ? App\Models\DoctorAppointment::formatMoney($appointment->remainingMinor(), $appointment->currency).' '.$appointment->currency : '—' }}</strong></td>
                    <td><span class="fcl-status is-{{ $paymentStatus }}"><i></i>{{ ['paid' => __('مسدد بالكامل'), 'partial' => __('تحصيل جزئي'), 'unpaid' => __('غير محصل')][$paymentStatus] }}</span></td>
                    <td><span class="fcl-appointment-state">{{ __($appointmentLabels[$appointment->status] ?? $appointment->status) }}</span></td>
                    <td><a class="fcl-action" href="{{ route('facility.collections.index', [...request()->except(['appointment', 'page']), 'appointment' => $appointment->id]) }}" data-facility-ajax-link><span class="material-symbols-outlined">{{ $canCollectAppointment && $canManage ? 'add_card' : 'visibility' }}</span>{{ $canCollectAppointment && $canManage ? __('تسجيل تحصيل') : __('عرض السجل') }}</a></td>
                </tr>
            @endforeach
            </tbody></table></div>
        @endif

        @if($appointments->hasPages())<div class="fcl-pagination" data-facility-collections-pagination>{{ $appointments->onEachSide(1)->links('facility.partials.pagination') }}</div>@endif
        <footer class="fcl-panel-foot"><span><span class="material-symbols-outlined">verified_user</span>{{ __('كل تحصيل مرتبط بالموعد والخدمة والطبيب وموظف المركز المنفّذ.') }}</span><span>{{ __('النتائج') }} <b class="font-num">{{ $appointments->firstItem() ?? 0 }}–{{ $appointments->lastItem() ?? 0 }}</b> {{ __('من') }} <b class="font-num">{{ $appointments->total() }}</b></span></footer>
    </section>
</main>

@if($selected)
    @php($closeUrl = route('facility.collections.index', request()->except(['appointment', 'page'])))
    <div class="facility-onboarding-modal fcl-modal" role="dialog" aria-modal="true" aria-labelledby="fcl-modal-title">
        <a class="facility-onboarding-modal-backdrop" href="{{ $closeUrl }}" data-facility-ajax-link aria-label="{{ __('إغلاق') }}"></a>
        <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
            <header><div><h2 id="fcl-modal-title">{{ __('التحصيل وسجل الدفعات') }}</h2><p>{{ $selected->patient_name }} · {{ __('موعد') }} <span class="font-num">#{{ $selected->id }}</span> · {{ $selected->doctor->name }}</p></div><a class="fcl-modal-close" href="{{ $closeUrl }}" data-facility-ajax-link aria-label="{{ __('إغلاق') }}"><span class="material-symbols-outlined">close</span></a></header>
            <div class="facility-onboarding-modal-body fcl-modal-body">
                <section class="fcl-modal-summary"><div><small>{{ __('الخدمة') }}</small><strong>{{ $selected->service_name }}</strong></div><div><small>{{ __('قيمة الخدمة') }}</small><strong class="font-num">{{ $selected->priceForDisplay() }} {{ $selected->currency }}</strong></div><div><small>{{ __('صافي المحصل') }}</small><strong class="font-num is-paid">{{ App\Models\DoctorAppointment::formatMoney($selected->paidMinor(), $selected->currency) }} {{ $selected->currency }}</strong></div><div><small>{{ __('المتبقي') }}</small><strong class="font-num is-due">{{ App\Models\DoctorAppointment::formatMoney($selected->remainingMinor(), $selected->currency) }} {{ $selected->currency }}</strong></div></section>

                @if($canManage && in_array($selected->status, ['confirmed', 'completed'], true) && $selected->remainingMinor() > 0)
                    <form id="fcl-payment-form" class="fcl-payment-form" method="POST" enctype="multipart/form-data" action="{{ route('facility.collections.store', $selected) }}" data-facility-ajax data-facility-confirm="{{ __('تأكيد تسجيل التحصيل؟') }}" data-facility-confirm-text="{{ __('سجّل المبلغ بعد استلامه فعليًا فقط. هذه العملية لا تسحب المال إلكترونيًا.') }}">
                        @csrf<input type="hidden" name="revision" value="{{ $selected->revision }}"><input type="hidden" name="request_key" value="{{ Illuminate\Support\Str::uuid() }}">
                        <h3><span class="material-symbols-outlined">add_card</span>{{ __('تسجيل دفعة جديدة') }}</h3>
                        <div class="facility-form-grid">
                            <div><label for="fcl-amount">{{ __('المبلغ المحصل الآن (:currency)', ['currency' => $selected->currency]) }}</label><input id="fcl-amount" name="amount" type="text" inputmode="decimal" value="{{ App\Models\DoctorAppointment::formatMoney($selected->remainingMinor(), $selected->currency) }}" required maxlength="14" autocomplete="off"><small>{{ __('يمكن تسجيل جزء من المتبقي.') }}</small></div>
                            <div><label for="fcl-method">{{ __('طريقة التحصيل') }}</label><select id="fcl-method" name="method" required>@foreach(App\Models\DoctorPayment::METHODS as $value => $label)<option value="{{ $value }}">{{ __($label) }}</option>@endforeach</select></div>
                            <div><label for="fcl-reason">{{ __('ملاحظة التحصيل') }}</label><input id="fcl-reason" name="reason" maxlength="500"></div>
                            <div class="fcl-proof-field" data-fcl-proof-field hidden>
                                <label for="fcl-transfer-proof">{{ __('صورة الحوالة البنكية') }}</label>
                                <label class="fcl-proof-upload" for="fcl-transfer-proof">
                                    <input id="fcl-transfer-proof" name="transfer_proof" type="file" accept="image/jpeg,image/png,image/webp" data-fcl-proof-input>
                                    <span class="material-symbols-outlined">add_photo_alternate</span>
                                    <span><strong data-fcl-proof-name>{{ __('اختر صورة الحوالة') }}</strong><small>{{ __('JPG أو PNG أو WebP · بحد أقصى 5 MB') }}</small></span>
                                </label>
                                <figure class="fcl-proof-preview" data-fcl-proof-preview hidden><img alt="{{ __('معاينة صورة الحوالة') }}"><button type="button" data-fcl-proof-clear aria-label="{{ __('إزالة صورة الحوالة') }}"><span class="material-symbols-outlined">close</span></button></figure>
                            </div>
                        </div>
                    </form>
                @elseif($selected->remainingMinor() === 0)
                    <div class="fcl-complete"><span class="material-symbols-outlined">check_circle</span><div><strong>{{ __('المبلغ مسدد بالكامل') }}</strong><p>{{ __('لا حاجة لتسجيل دفعة جديدة لهذا الموعد.') }}</p></div></div>
                @else
                    <div class="fcl-warning-box"><span class="material-symbols-outlined">info</span><div><strong>{{ __('التحصيل غير متاح') }}</strong><p>{{ __('راجع حالة الموعد أو صلاحيات حساب المركز.') }}</p></div></div>
                @endif

                <section class="fcl-ledger"><header><h3>{{ __('سجل الدفعات') }}</h3><span>{{ $selected->payments->count() }} {{ __('قيد') }}</span></header>
                    @forelse($selected->payments as $payment)
                        <article><div class="fcl-ledger-main"><span class="material-symbols-outlined">{{ $payment->kind === 'payment' ? 'payments' : 'undo' }}</span><div><strong>{{ $payment->kind === 'payment' ? __('تحصيل يدوي') : ($payment->kind === 'refund' ? __('استرداد موثق') : __('قيد عكسي')) }}</strong><small class="font-num">{{ $payment->receiptReference() }} · {{ $payment->created_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</small><em>{{ __('سجله:') }} {{ $payment->kind === 'refund' ? __('إدارة ثيرا') : ($payment->facilityUser?->name ?: $selected->doctor->name) }}</em></div></div><strong class="font-num {{ $payment->amount_minor < 0 ? 'is-reversal' : 'is-paid' }}">{{ $payment->amountForDisplay() }} {{ $payment->currency }}</strong><div class="fcl-ledger-actions"><a href="{{ route('facility.collections.receipt', $payment) }}" target="_blank" rel="noopener"><span class="material-symbols-outlined">receipt_long</span>{{ __('الإيصال') }}</a>@if($payment->transfer_proof)<a href="{{ route('facility.collections.transfer-proof', $payment) }}" target="_blank" rel="noopener"><span class="material-symbols-outlined">image</span>{{ __('صورة الحوالة') }}</a>@endif @if($payment->reversal)<span>{{ __('عُكس بقيد مستقل') }}</span>@endif</div>
                            @if($canManage && $payment->kind === 'payment' && ! $payment->reversal && ! $selected->queueEntry)
                                <details><summary>{{ __('تصحيح قيد خاطئ') }}</summary><form method="POST" action="{{ route('facility.collections.reverse', $payment) }}" data-facility-ajax data-facility-confirm="{{ __('عكس قيد التحصيل كاملًا؟') }}" data-facility-confirm-text="{{ __('سيُحفظ قيد عكسي مستقل ولن يُحذف الأصل.') }}">@csrf<input type="hidden" name="revision" value="{{ $selected->revision }}"><input type="hidden" name="request_key" value="{{ Illuminate\Support\Str::uuid() }}"><label for="fcl-reverse-{{ $payment->id }}">{{ __('سبب التصحيح') }}</label><input id="fcl-reverse-{{ $payment->id }}" name="reason" required minlength="3" maxlength="500"><button type="submit">{{ __('حفظ القيد العكسي') }}</button></form></details>
                            @endif
                        </article>
                    @empty<div class="fcl-ledger-empty">{{ __('لا توجد دفعات مسجلة لهذا الموعد.') }}</div>@endforelse
                </section>
            </div>
            <footer class="fcl-modal-actions">@if($canManage && in_array($selected->status, ['confirmed', 'completed'], true) && $selected->remainingMinor() > 0)<button type="submit" form="fcl-payment-form" class="facility-primary-button"><span class="material-symbols-outlined">save</span>{{ __('حفظ التحصيل وإصدار إيصال') }}</button>@endif<a class="facility-secondary-button" href="{{ $closeUrl }}" data-facility-ajax-link>{{ __('إغلاق') }}</a></footer>
        </section>
    </div>
@endif
</body>
</html>
