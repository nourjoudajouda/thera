<!doctype html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} {{ $reference }} — THERA</title>
    @include('partials.favicon')
    @include('alerts')
    @include('facility.partials.client-translations')
    <link href="https://fonts.googleapis.com/css2?family=Tajawal:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap{{ app()->isLocale('ar') ? '.rtl' : '' }}.min.css" rel="stylesheet">
    <link rel="stylesheet" href="{{ asset('css/prescription-print.css') }}">
    <script src="{{ asset('js/facility-document-print.js') }}" defer></script>
</head>
<body>
    <nav class="print-toolbar" aria-label="{{ __('إجراءات المستند') }}"><div><strong>{{ __('معاينة مستند الطبيب المعتمد') }}</strong><small>{{ __('المحتوى والختم للقراءة فقط، وسيُسجل طلب الطباعة باسم موظف المركز.') }}</small></div><div class="d-flex flex-wrap gap-2"><a class="btn btn-light border" href="{{ route('facility.documents.index') }}">{{ __('العودة للمستندات') }}</a>@if($canPrint)<button class="btn btn-primary" type="button" id="facility-document-print-button" data-url="{{ $printUrl }}">{{ __('طباعة / حفظ PDF') }}</button>@else<span class="btn btn-light border disabled" aria-disabled="true">{{ __('لا تملك صلاحية الطباعة') }}</span>@endif</div></nav>

    <main class="prescription-document">
        <header class="document-heading"><div><span class="document-eyebrow">{{ $title }}</span><h1>{{ $snapshot['doctor_name'] ?? __('اسم الطبيب غير محفوظ') }}</h1><p>{{ $snapshot['professional_title'] ?? '' }}</p><p>{{ __('نسخة معتمدة صادرة ضمن زيارة المركز') }}</p></div><div class="document-brand">@if($snapshot['logo_data_uri'] ?? null)<img src="{{ $snapshot['logo_data_uri'] }}" alt="THERA">@else<strong>THERA</strong>@endif</div></header>
        <section class="document-context" aria-label="{{ __('بيانات المستند') }}"><div><span>{{ __('اسم المريض') }}</span><strong>{{ $snapshot['patient_name'] ?? __('غير محفوظ') }}</strong></div><div><span>{{ __('رقم التواصل') }}</span><strong dir="ltr">{{ $snapshot['patient_phone'] ?? '—' }}</strong></div><div><span>{{ __('الجهة المرتبطة بالزيارة') }}</span><strong>{{ $snapshot['facility_name'] ?? __('غير محفوظة') }}</strong></div><div><span>{{ __('تاريخ الزيارة') }}</span><strong dir="ltr">{{ $snapshot['visit_date'] ?? __('غير محفوظ') }}</strong></div><div><span>{{ __('مرجع المستند') }}</span><strong>{{ $reference }}</strong></div><div><span>{{ __('تاريخ الاعتماد — توقيت فلسطين') }}</span><strong dir="ltr">{{ $issuedAt->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</strong></div></section>

        @if($type === 'prescription')
            <section aria-labelledby="document-content-title"><h2 id="document-content-title">{{ __('الأدوية والتعليمات') }}</h2>@forelse($content['items'] ?? [] as $item)<article class="document-medication"><header><span class="medication-number">{{ $loop->iteration }}</span><div><h3>{{ $item['name'] ?? '' }}</h3><p>{{ collect([$item['active_ingredient'] ?? null, $item['strength'] ?? null, $item['dosage_form'] ?? null])->filter()->join(' · ') }}</p></div></header><dl class="medication-details"><div><dt>{{ __('الجرعة') }}</dt><dd>{{ $item['dose'] ?? '—' }}</dd></div><div><dt>{{ __('التكرار') }}</dt><dd>{{ $item['frequency'] ?? '—' }}</dd></div><div><dt>{{ __('المدة') }}</dt><dd>{{ $item['duration'] ?? '—' }}</dd></div><div><dt>{{ __('الكمية') }}</dt><dd>{{ $item['quantity'] ?? '—' }}</dd></div></dl>@if($item['instructions'] ?? null)<div class="document-instructions"><strong>{{ __('تعليمات الاستخدام') }}</strong><p>{{ $item['instructions'] }}</p></div>@endif</article>@empty<p>{{ __('لا توجد عناصر دوائية في النسخة المعتمدة.') }}</p>@endforelse</section>
            @if($content['notes'] ?? null)<section class="document-notes"><h2>{{ __('ملاحظات الطبيب') }}</h2><p>{{ $content['notes'] }}</p></section>@endif
        @elseif(in_array($type, ['lab_order', 'radiology_order'], true))
            <section aria-labelledby="document-content-title"><h2 id="document-content-title">{{ __('الفحوصات المطلوبة') }}</h2>@forelse($content['items'] ?? [] as $item)<article class="document-medication"><header><span class="medication-number">{{ $loop->iteration }}</span><div><h3>{{ $item['name'] ?? '' }}</h3>@if($item['body_area'] ?? null)<p>{{ __('المنطقة / العضو:') }} {{ $item['body_area'] }}</p>@endif</div></header>@if($item['instructions'] ?? null)<div class="document-instructions"><strong>{{ __('تعليمات الفحص') }}</strong><p>{{ $item['instructions'] }}</p></div>@endif</article>@empty<p>{{ __('لا توجد فحوصات مدونة في النسخة المعتمدة.') }}</p>@endforelse</section>
            @foreach(['clinical_context' => __('السياق السريري'), 'clinical_question' => __('السؤال السريري'), 'instructions' => __('تعليمات عامة للطلب')] as $field => $label)@if(filled($content[$field] ?? null))<section class="document-notes"><h2>{{ __($label) }}</h2><p>{{ $content[$field] }}</p></section>@endif @endforeach
        @else
            @foreach(['complaint' => __('الشكوى الرئيسية'), 'assessment' => __('التقييم الطبي'), 'diagnosis' => __('التشخيص'), 'treatment_plan' => __('الخطة العلاجية'), 'followup_plan' => __('خطة المتابعة')] as $field => $label)@if(filled($content[$field] ?? null))<section class="document-notes"><h2>{{ __($label) }}</h2><p>{{ $content[$field] }}</p></section>@endif @endforeach
        @endif

        <footer class="document-footer"><div>@if($snapshot['stamp_data_uri'] ?? null)<img class="document-stamp" src="{{ $snapshot['stamp_data_uri'] }}" alt="{{ __('ختم الطبيب المحفوظ مع المستند') }}">@else<div class="missing-stamp">{{ __('لا يوجد ختم محفوظ مع هذا الإصدار. لا يستطيع المركز إضافة ختم أو تغييره.') }}</div>@endif</div><div><strong>{{ $reference }} · {{ __('نسخة طباعة من المركز') }}</strong><p>{{ __('اعتماد المستند أو طباعته لا يعني صرف الدواء أو تنفيذ الفحص.') }}</p><small>{{ __('لا يمكن تعديل النص الطبي أو ختم الطبيب من لوحة المركز.') }}</small><small>{{ __('فتح نافذة الطباعة يسجل كطلب طباعة، وليس إثباتًا للطباعة الورقية الفعلية.') }}</small></div></footer>
    </main>
</body>
</html>
