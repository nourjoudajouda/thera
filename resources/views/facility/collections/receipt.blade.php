<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('إيصال') }} {{ $payment->receiptReference() }} - THERA</title>
    @include('partials.favicon')
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;600;700&family=Tajawal:wght@400;500;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/facility-collections-receipt.css') }}">
</head>
<body>
<main class="fcl-receipt">
    <header><img src="{{ asset('images/doctor/thera-logo.png') }}" alt="THERA"><div><small>{{ $facility->name }}</small><h1>{{ __('إيصال') }} {{ $payment->kind === 'payment' ? __('تحصيل') : ($payment->kind === 'refund' ? __('استرداد موثق') : __('قيد عكسي')) }}</h1><p class="font-num">{{ $payment->receiptReference() }}</p></div></header>
    <section class="fcl-receipt-amount"><span>{{ __('المبلغ') }}</span><strong class="font-num">{{ $payment->amountForDisplay() }} {{ $payment->currency }}</strong><small>{{ __(App\Models\DoctorPayment::METHODS[$payment->method] ?? $payment->method) }}</small></section>
    <dl><dt>{{ __('المريض') }}</dt><dd>{{ $payment->receipt_snapshot['patient_name'] }}</dd><dt>{{ __('الخدمة') }}</dt><dd>{{ $payment->receipt_snapshot['service_name'] }}</dd><dt>{{ __('المنشأة') }}</dt><dd>{{ $payment->receipt_snapshot['facility_name'] }}</dd><dt>{{ __('الطبيب') }}</dt><dd>{{ $payment->doctor->name }}</dd><dt>{{ __('مسجل القيد') }}</dt><dd>{{ $payment->kind === 'refund' ? __('إدارة ثيرا') : ($payment->facilityUser?->name ?: $payment->doctor->name) }}</dd><dt>{{ __('رقم الموعد') }}</dt><dd class="font-num">#{{ $payment->doctor_appointment_id }}</dd><dt>{{ __('تاريخ التسجيل') }}</dt><dd class="font-num">{{ $payment->created_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</dd>@if($payment->reference)<dt>{{ __('مرجع التحويل') }}</dt><dd>{{ $payment->reference }}</dd>@endif @if($payment->original)<dt>{{ __('الإيصال الأصلي') }}</dt><dd class="font-num">{{ $payment->original->receiptReference() }}</dd>@endif @if($payment->reversal)<dt>{{ __('حالة القيد') }}</dt><dd>{{ __('عُكس بقيد') }} {{ $payment->reversal->receiptReference() }}</dd>@endif</dl>
    @if($payment->reason)<p class="fcl-receipt-note">{{ $payment->reason }}</p>@endif
    <footer><p>{{ __('إيصال تحصيل داخلي، وليس فاتورة ضريبية. القيد العكسي لا يعني تنفيذ استرداد مالي فعلي.') }}</p><button type="button" onclick="window.print()">{{ __('طباعة الإيصال') }}</button></footer>
</main>
</body>
</html>
