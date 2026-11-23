<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('وثائق اعتماد المركز - THERA') }}</title>
    @include('facility.partials.assets')
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

@php
    $hasLicenseDetails = filled($verificationRequest?->license_number) && filled($verificationRequest?->license_issuer);
    $hasRequiredDocuments = $uploadedRequiredDocumentsCount === $requiredDocumentsCount;
    $isVerificationReady = $hasLicenseDetails && $hasRequiredDocuments;
    $documentPresentations = [
        'license' => ['icon' => 'id_card', 'description' => __('نسخة واضحة وكاملة من ترخيص المركز الطبي ساري المفعول.')],
        'registration' => ['icon' => 'domain', 'description' => __('مستند رسمي يظهر اسم المنشأة ورقم تسجيلها أو نشاطها.')],
        'representative_identity' => ['icon' => 'badge', 'description' => __('هوية الشخص المسؤول عن إدارة حساب المركز والتحقق من صفته.')],
        'account_authorization' => ['icon' => 'approval_delegation', 'description' => __('يُرفق عندما يدير الحساب شخص مفوض وليس مالك المنشأة.')],
    ];
@endphp

<main class="facility-main facility-onboarding-main facility-verification-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('مسار الصفحة') }}">
        <a href="{{ route('facility.dashboard') }}">{{ __('الرئيسية') }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <a href="{{ route('facility.onboarding.services.edit') }}" data-facility-ajax-link>{{ __('التخصصات والخدمات') }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>{{ __('وثائق الاعتماد') }}</strong>
    </nav>

    <section class="facility-onboarding-heading">
        <div>
            <h1>{{ __('وثائق اعتماد المركز الطبي') }}</h1>
            <p>{{ __('أدخل بيانات الترخيص وارفع الوثائق المطلوبة لإرسال الملف إلى فريق الاعتماد.') }}</p>
        </div>
        <span class="facility-draft-pill"><span class="material-symbols-outlined">edit_note</span>{{ __('مسودة قابلة للتعديل') }}</span>
    </section>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif

    @if ($errors->any())
        <div class="facility-alert facility-alert-error" role="alert">
            <span class="material-symbols-outlined">error</span>
            <div><strong>{{ __('تعذّر إكمال العملية') }}</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>
        </div>
    @endif

    <section class="facility-panel facility-onboarding-progress" aria-label="{{ __('مراحل استكمال الملف') }}">
        <div class="facility-onboarding-progress-head">
            <div><strong>{{ __('تجهيز وثائق المركز') }}</strong><span>{{ __('الخطوة الأخيرة قبل إرسال طلب الاعتماد') }}</span></div>
            <span>{{ __('الخطوة') }} <b>3</b> {{ __('من') }} <b>3</b></span>
        </div>
        <div class="facility-onboarding-progress-line is-step-three" aria-hidden="true"><span></span></div>
        <ol class="facility-onboarding-stages">
            <li class="is-complete"><span class="material-symbols-outlined">check</span><strong>{{ __('البيانات الأساسية') }}</strong></li>
            <li class="is-complete"><span class="material-symbols-outlined">check</span><strong>{{ __('التخصصات والخدمات') }}</strong></li>
            <li class="is-current" aria-current="step"><span>3</span><strong>{{ __('وثائق الاعتماد') }}</strong></li>
        </ol>
    </section>

    <section class="facility-verification-guide" aria-label="{{ __('خطوات تجهيز طلب الاعتماد') }}">
        <div class="facility-verification-guide-heading">
            <span class="material-symbols-outlined">route</span>
            <div><strong>{{ __('أكمل الطلب بهذا الترتيب') }}</strong><small>{{ __('ثلاث مهام قصيرة تفصلك عن إرسال ملف المركز للمراجعة.') }}</small></div>
        </div>
        <ol>
            <li class="{{ $hasLicenseDetails ? 'is-complete' : 'is-current' }}"><span>{{ $hasLicenseDetails ? 'check' : '1' }}</span><div><strong>{{ __('بيانات الترخيص') }}</strong><small>{{ __('رقم الترخيص والجهة المصدرة') }}</small></div></li>
            <li class="{{ $hasRequiredDocuments ? 'is-complete' : ($hasLicenseDetails ? 'is-current' : '') }}"><span>{{ $hasRequiredDocuments ? 'check' : '2' }}</span><div><strong>{{ __('الوثائق الأساسية') }}</strong><small>{{ __(':count من :total مرفوعة', ['count' => $uploadedRequiredDocumentsCount, 'total' => $requiredDocumentsCount]) }}</small></div></li>
            <li class="{{ $isVerificationReady ? 'is-current' : '' }}"><span>3</span><div><strong>{{ __('المراجعة والإرسال') }}</strong><small>{{ __('تأكيد صحة البيانات وإرسال الطلب') }}</small></div></li>
        </ol>
    </section>

    <div class="facility-verification-layout">
        <div class="facility-verification-content">
            <form class="facility-panel facility-license-form" method="POST" action="{{ route('facility.onboarding.verification.details.update') }}" data-facility-ajax>
                @csrf
                @method('PUT')
                <header class="facility-form-section-heading">
                    <span class="facility-section-step">1</span>
                    <span class="facility-section-mark"><span class="material-symbols-outlined">id_card</span></span>
                    <div><h2>{{ __('بيانات ترخيص المنشأة') }}</h2><p>{{ __('اكتب البيانات تمامًا كما تظهر في الوثيقة الرسمية.') }}</p></div>
                    <span class="facility-section-status {{ $hasLicenseDetails ? 'is-complete' : '' }}"><span class="material-symbols-outlined">{{ $hasLicenseDetails ? 'check_circle' : 'pending' }}</span>{{ $hasLicenseDetails ? __('محفوظة') : __('بانتظار الحفظ') }}</span>
                </header>
                <div class="facility-form-grid facility-license-fields">
                    <div>
                        <label for="license_number">{{ __('رقم ترخيص المنشأة') }} <span aria-hidden="true">*</span></label>
                        <input id="license_number" name="license_number" value="{{ old('license_number', $verificationRequest?->license_number) }}" maxlength="65" required placeholder="{{ __('مثال: MC-2026-0001') }}" dir="ltr">
                        <small>{{ __('أدخل الرقم دون اختصارات إضافية.') }}</small>
                    </div>
                    <div>
                        <label for="license_issuer">{{ __('الجهة المصدرة للترخيص') }} <span aria-hidden="true">*</span></label>
                        <input id="license_issuer" name="license_issuer" value="{{ old('license_issuer', $verificationRequest?->license_issuer) }}" maxlength="100" required placeholder="{{ __('مثال: وزارة الصحة') }}">
                        <small>{{ __('اكتب الاسم الرسمي للجهة كما يظهر في الترخيص.') }}</small>
                    </div>
                </div>
                <footer class="facility-card-footer">
                    <span><span class="material-symbols-outlined">info</span>{{ __('احفظ هذه البيانات قبل الانتقال إلى رفع الوثائق.') }}</span>
                    <button class="facility-secondary-button" type="submit"><span class="material-symbols-outlined">save</span>{{ __('حفظ بيانات الترخيص') }}</button>
                </footer>
            </form>

            <section class="facility-panel facility-documents-panel">
                <header class="facility-form-section-heading">
                    <span class="facility-section-step">2</span>
                    <span class="facility-section-mark"><span class="material-symbols-outlined">folder_open</span></span>
                    <div><h2>{{ __('وثائق الاعتماد') }}</h2><p>{{ __('ارفع ملفًا واضحًا لكل نوع؛ الصيغ المقبولة PDF أو JPG أو PNG.') }}</p></div>
                    <span class="facility-documents-counter">{{ __(':count من :total أساسية', ['count' => $uploadedRequiredDocumentsCount, 'total' => $requiredDocumentsCount]) }}</span>
                </header>
                <div class="facility-document-list">
                    @foreach ([true => ['title' => __('الوثائق الأساسية'), 'description' => __('مطلوبة لإرسال طلب الاعتماد')], false => ['title' => __('وثائق داعمة'), 'description' => __('ارفعها عند انطباقها على مسؤول المركز')]] as $required => $group)
                        @php($groupDocuments = $verificationDocuments->where('required', $required))
                        <section class="facility-document-group" aria-label="{{ $group['title'] }}">
                            <div class="facility-document-group-heading">
                                <div><strong>{{ $group['title'] }}</strong><small>{{ $group['description'] }}</small></div>
                                <span>{{ $groupDocuments->where('uploaded', true)->count() }} / {{ $groupDocuments->count() }}</span>
                            </div>
                            <div class="facility-document-group-list">
                                @foreach ($groupDocuments as $document)
                                    @php($presentation = $documentPresentations[$document['type']] ?? ['icon' => 'description', 'description' => __('مستند داعم لطلب اعتماد المركز الطبي.')])
                                    <article class="facility-document-card {{ $document['uploaded'] ? 'is-uploaded' : '' }}">
                                        <span class="facility-document-icon material-symbols-outlined">{{ $presentation['icon'] }}</span>
                                        <div class="facility-document-copy">
                                            <div>
                                                <strong>{{ __($document['label']) }}</strong>
                                                <span class="{{ $document['required'] ? 'is-required' : 'is-optional' }}">{{ $document['required'] ? __('أساسي') : __('اختياري') }}</span>
                                            </div>
                                            <p>{{ $presentation['description'] }}</p>
                                            @if ($document['uploaded'])
                                                <div class="facility-document-file"><span class="material-symbols-outlined">attach_file</span><span>{{ $document['original_name'] }}</span><b>{{ number_format(($document['size'] ?? 0) / 1024, 0) }} KB</b></div>
                                            @else
                                                <div class="facility-document-empty"><span class="material-symbols-outlined">info</span>{{ __('لم يتم اختيار ملف لهذا المستند بعد.') }}</div>
                                            @endif
                                        </div>
                                        <div class="facility-document-actions">
                                            <span class="facility-document-state {{ $document['uploaded'] ? 'is-uploaded' : ($document['required'] ? 'is-missing' : 'is-optional') }}"><span class="material-symbols-outlined">{{ $document['uploaded'] ? 'check_circle' : ($document['required'] ? 'error' : 'remove_circle_outline') }}</span>{{ $document['uploaded'] ? __('تم الرفع') : ($document['required'] ? __('بانتظار الرفع') : __('اختياري')) }}</span>
                                            @if ($document['uploaded'])
                                                <a href="{{ $document['download_url'] }}" class="facility-document-action" aria-label="{{ __('تنزيل') }} {{ __($document['label']) }}" title="{{ __('تنزيل الملف') }}"><span class="material-symbols-outlined">download</span></a>
                                                <form method="POST" action="{{ route('facility.onboarding.verification.documents.destroy', $document['type']) }}" data-facility-ajax data-facility-confirm="{{ __('حذف المستند؟') }}" data-facility-confirm-text="{{ __('سيُحذف :document من مسودة الاعتماد.', ['document' => __($document['label'])]) }}">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button class="facility-document-action is-danger" type="submit" aria-label="{{ __('حذف') }} {{ __($document['label']) }}" title="{{ __('حذف الملف') }}"><span class="material-symbols-outlined">delete</span></button>
                                                </form>
                                            @endif
                                            <form method="POST" action="{{ route('facility.onboarding.verification.documents.store') }}" enctype="multipart/form-data" data-facility-ajax data-verification-upload-form>
                                                @csrf
                                                <input type="hidden" name="document_type" value="{{ $document['type'] }}">
                                                <input id="document-{{ $document['type'] }}" class="facility-document-input" type="file" name="document" accept=".pdf,.jpg,.jpeg,.png" @required(! $document['uploaded'])>
                                                <button class="facility-document-upload" type="button" data-verification-upload-trigger><span class="material-symbols-outlined">{{ $document['uploaded'] ? 'swap_horiz' : 'upload' }}</span>{{ $document['uploaded'] ? __('استبدال الملف') : __('اختيار ورفع ملف') }}</button>
                                            </form>
                                        </div>
                                    </article>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
                <div class="facility-documents-note"><span class="material-symbols-outlined">shield_lock</span><div><strong>{{ __('ملفاتك خاصة وآمنة') }}</strong><span>{{ __('الحد الأقصى 10MB لكل ملف، ولا تظهر هذه الوثائق للعامة.') }}</span></div></div>
            </section>
        </div>

        <aside class="facility-verification-aside">
            <section class="facility-panel facility-readiness-card">
                <div class="facility-readiness-heading"><span class="facility-section-step">3</span><div class="facility-readiness-icon"><span class="material-symbols-outlined">fact_check</span></div><div><h2>{{ __('جاهزية طلب الاعتماد') }}</h2><p>{{ __('ملخص مباشر لما تم وما تبقى.') }}</p></div></div>
                <span class="facility-readiness-state {{ $isVerificationReady ? 'is-ready' : '' }}"><span class="material-symbols-outlined">{{ $isVerificationReady ? 'check_circle' : 'hourglass_top' }}</span>{{ $isVerificationReady ? __('جاهز للإرسال') : __('يحتاج استكمال') }}</span>
                <div class="facility-readiness-count"><strong>{{ $uploadedRequiredDocumentsCount }}</strong><span>{{ __('من :total وثائق أساسية', ['total' => $requiredDocumentsCount]) }}</span></div>
                <div class="facility-readiness-track"><span style="width: {{ $requiredDocumentsCount ? ($uploadedRequiredDocumentsCount / $requiredDocumentsCount) * 100 : 0 }}%"></span></div>
                <ul>
                    <li class="{{ $hasLicenseDetails ? 'is-ready' : '' }}"><span class="material-symbols-outlined">{{ $hasLicenseDetails ? 'check_circle' : 'radio_button_unchecked' }}</span><div><strong>{{ __('بيانات الترخيص') }}</strong><small>{{ __('الرقم والجهة المصدرة') }}</small></div><b>{{ $hasLicenseDetails ? __('مكتملة') : __('ناقصة') }}</b></li>
                    <li class="{{ $hasRequiredDocuments ? 'is-ready' : '' }}"><span class="material-symbols-outlined">{{ $hasRequiredDocuments ? 'check_circle' : 'radio_button_unchecked' }}</span><div><strong>{{ __('الوثائق الأساسية') }}</strong><small>{{ __(':count من :total مرفوعة', ['count' => $uploadedRequiredDocumentsCount, 'total' => $requiredDocumentsCount]) }}</small></div><b>{{ $hasRequiredDocuments ? __('مكتملة') : __('ناقصة') }}</b></li>
                </ul>
                <div class="facility-readiness-info"><span class="material-symbols-outlined">info</span>{{ __('الإرسال يبدأ عملية المراجعة ولا يعني الموافقة الفورية.') }}</div>
            </section>

            <section class="facility-panel facility-submit-card">
                <h2>{{ __('مراجعة وإرسال الطلب') }}</h2>
                <p>{{ __('بعد الإرسال لن تتمكن من تعديل البيانات أو الوثائق حتى يصدر قرار المراجعة.') }}</p>
                <div class="facility-submit-warning"><span class="material-symbols-outlined">warning</span>{{ __('راجع أسماء الملفات ووضوحها قبل المتابعة.') }}</div>
                <form method="POST" action="{{ route('facility.onboarding.verification.submit') }}" data-facility-ajax data-thera-confirm="{{ __('إرسال طلب الاعتماد؟') }}" data-thera-confirm-text="{{ __('سيُرسل الطلب إلى الإدارة، ولن تتمكن من تعديل الوثائق أثناء المراجعة.') }}" data-thera-confirm-button="{{ __('نعم، إرسال الطلب') }}">
                    @csrf
                    <label class="facility-verification-consent"><input type="checkbox" name="consent" value="1" required><span>{{ __('أقر بصحة بيانات المركز والوثائق المرفوعة.') }}</span></label>
                    <button class="facility-primary-button" type="submit" @disabled(! $isVerificationReady)><span class="material-symbols-outlined">send</span>{{ __('إرسال الطلب للمراجعة') }}</button>
                </form>
            </section>
        </aside>
    </div>

    <div class="facility-onboarding-actions facility-verification-footer">
        <a class="facility-secondary-button" href="{{ route('facility.onboarding.services.edit') }}" data-facility-ajax-link><span class="material-symbols-outlined">arrow_forward</span>{{ __('السابق') }}</a>
        <span class="facility-onboarding-requirement"><span class="material-symbols-outlined">lock</span>{{ __('تُحفظ الوثائق في مساحة خاصة ولا تظهر للعامة.') }}</span>
    </div>
</main>
</body>
</html>
