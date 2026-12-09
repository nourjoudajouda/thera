<!DOCTYPE html>
<html lang="{{ app()->getLocale() }}" dir="{{ app()->isLocale('ar') ? 'rtl' : 'ltr' }}">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('حالة اعتماد المركز - THERA') }}</title>
    @include('facility.partials.assets')
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

@php
    $statusContent = match ($verificationRequest->status) {
        'approved' => [
            'title' => __('تم اعتماد المركز الطبي'),
            'caption' => __('اكتملت مراجعة الطلب بنجاح وتم اعتماد المركز. يمكنك الآن الانتقال إلى لوحة تشغيل المركز وإدارة خدماته.'),
            'state' => 'approved',
            'icon' => 'check_circle',
            'pill' => __('تم الاعتماد'),
            'documents' => __('مقبولة'),
            'decision' => __('معتمد'),
            'advice_title' => __('المركز جاهز للتشغيل'),
            'advice_text' => __('يمكنك الآن إدارة الأطباء والمواعيد والخدمات من لوحة المركز الطبي ضمن الصلاحيات المعتمدة.'),
        ],
        'changes_required' => [
            'title' => __('الطلب بحاجة إلى استكمال'),
            'caption' => __('توجد ملاحظات على الطلب. راجع تفاصيل المراجعة وحدّث الوثائق المطلوبة، ثم أعد إرسال الطلب.'),
            'state' => 'changes',
            'icon' => 'edit_document',
            'pill' => __('مطلوب استكمال'),
            'documents' => __('تحتاج إلى استكمال'),
            'decision' => __('بانتظار إعادة التقديم'),
            'advice_title' => __('الملاحظات المطلوب معالجتها'),
            'advice_text' => $verificationRequest->rejection_reason ?: __('يرجى مراجعة بيانات الترخيص والوثائق المرفوعة ثم إعادة إرسال الطلب.'),
        ],
        'rejected' => [
            'title' => __('لم يتم اعتماد الطلب'),
            'caption' => __('اكتملت مراجعة الطلب وتعذّر اعتماده بصورته الحالية. راجع سبب القرار قبل بدء طلب جديد.'),
            'state' => 'rejected',
            'icon' => 'cancel',
            'pill' => __('غير معتمد'),
            'documents' => __('تمت مراجعتها'),
            'decision' => __('غير معتمد'),
            'advice_title' => __('تفاصيل قرار المراجعة'),
            'advice_text' => $verificationRequest->rejection_reason ?: __('يرجى مراجعة بيانات الترخيص والوثائق المرفوعة قبل إعادة التقديم.'),
        ],
        default => [
            'title' => __('طلب المركز قيد المراجعة'),
            'caption' => __('تجري مراجعة بيانات المركز ووثائقه من فريق الاعتماد. سيظهر هنا أي قرار أو ملاحظة مرتبطة بطلبك.'),
            'state' => 'review',
            'icon' => 'hourglass_top',
            'pill' => __('قيد المراجعة'),
            'documents' => __('قيد المراجعة'),
            'decision' => __('لم يصدر بعد'),
            'advice_title' => __('ما الذي يحدث الآن؟'),
            'advice_text' => __('لا يوجد إجراء مطلوب منك حاليًا. عند اكتمال المراجعة ستظهر النتيجة وأي ملاحظات مطلوبة في هذه الصفحة.'),
        ],
    };
@endphp

<main class="facility-main facility-onboarding-main facility-status-page">
    <nav class="facility-breadcrumb" aria-label="{{ __('مسار الصفحة') }}">
        <a href="{{ route('facility.dashboard') }}">{{ __('الرئيسية') }}</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>{{ __('حالة الاعتماد') }}</strong>
    </nav>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="facility-alert facility-alert-error" role="alert"><span class="material-symbols-outlined">error</span><div><strong>{{ __('تعذّر إكمال العملية') }}</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
    @endif

    <section class="facility-status-case" data-state="{{ $statusContent['state'] }}" aria-labelledby="verification-status-heading">
        <div class="facility-status-heading">
            <span class="facility-status-main-icon material-symbols-outlined" aria-hidden="true">{{ $statusContent['icon'] }}</span>
            <div class="facility-status-heading-copy">
                <span class="facility-status-eyebrow">{{ __('طلب اعتماد المنشأة') }}</span>
                <h1 id="verification-status-heading">{{ $statusContent['title'] }}</h1>
            </div>
            <span class="facility-status-pill">{{ $statusContent['pill'] }}</span>
        </div>
        <p class="facility-status-caption">{{ $statusContent['caption'] }}</p>
        <div class="facility-status-case-meta">
            <div><span>{{ __('رقم الطلب') }}</span><strong dir="ltr">{{ $verificationRequest->reference }}</strong></div>
            <div><span>{{ __('نوع الطلب') }}</span><strong>{{ __('اعتماد مركز طبي') }}</strong></div>
            <div><span>{{ __('تاريخ الإرسال') }}</span><strong>{{ $verificationRequest->submitted_at?->translatedFormat(__('d F Y، h:i A')) ?: __('غير متوفر') }}</strong></div>
        </div>
    </section>

    <div class="facility-status-template-grid">
        <div class="facility-status-primary-column">
            <section class="facility-status-detail-card facility-status-timeline-card" aria-labelledby="approval-timeline-heading">
                <header>
                    <span class="material-symbols-outlined" aria-hidden="true">monitoring</span>
                    <div><h2 id="approval-timeline-heading">{{ __('مراحل طلب الاعتماد') }}</h2><p>{{ __('يتم توثيق كل مرحلة من مراحل المراجعة.') }}</p></div>
                </header>
                <div class="facility-status-card-body">
                    <ol class="facility-status-process">
                        <li class="is-complete">
                            <span class="material-symbols-outlined" aria-hidden="true">check</span>
                            <div><strong>{{ __('إرسال طلب الاعتماد') }}</strong><small>{{ $verificationRequest->submitted_at?->translatedFormat(__('d F Y، h:i A')) ?: __('تم استلام الطلب') }}</small></div>
                        </li>
                        <li class="{{ $verificationRequest->status !== 'submitted' ? 'is-complete' : 'is-current' }}">
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $verificationRequest->status !== 'submitted' ? 'check' : 'search' }}</span>
                            <div><strong>{{ __('مراجعة الوثائق والبيانات') }}</strong><small>{{ $verificationRequest->status === 'submitted' ? __('الطلب في مرحلة التحقق الآن') : __('اكتملت مراجعة بيانات المركز ووثائقه') }}</small></div>
                        </li>
                        <li class="{{ $verificationRequest->status !== 'submitted' ? 'is-current' : '' }} is-{{ $statusContent['state'] }}">
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $verificationRequest->status === 'approved' ? 'check' : ($verificationRequest->status === 'submitted' ? 'schedule' : 'gavel') }}</span>
                            <div><strong>{{ __('قرار الاعتماد') }}</strong><small>{{ $verificationRequest->decided_at?->translatedFormat(__('d F Y، h:i A')) ?: __('بانتظار اكتمال المراجعة') }}</small></div>
                        </li>
                    </ol>
                </div>
            </section>

            <section class="facility-status-detail-card" aria-labelledby="request-details-heading">
                <header>
                    <span class="material-symbols-outlined" aria-hidden="true">description</span>
                    <div><h2 id="request-details-heading">{{ __('تفاصيل الطلب') }}</h2><p>{{ __('آخر تحديث') }} {{ $verificationRequest->updated_at->locale(app()->getLocale())->diffForHumans() }}</p></div>
                </header>
                <dl class="facility-status-details-grid">
                    <div><dt>{{ __('رقم الطلب') }}</dt><dd dir="ltr">{{ $verificationRequest->reference }}</dd></div>
                    <div><dt>{{ __('رقم الترخيص') }}</dt><dd dir="ltr">{{ $verificationRequest->license_number }}</dd></div>
                    <div><dt>{{ __('الجهة المصدرة') }}</dt><dd>{{ $verificationRequest->license_issuer }}</dd></div>
                    <div><dt>{{ __('الوثائق المرفوعة') }}</dt><dd>{{ count($verificationRequest->documents ?? []) }} {{ __('ملفات') }}</dd></div>
                    <div><dt>{{ __('حالة الوثائق') }}</dt><dd>{{ $statusContent['documents'] }}</dd></div>
                    <div><dt>{{ __('قرار الطلب') }}</dt><dd>{{ $statusContent['decision'] }}</dd></div>
                </dl>
            </section>

            <section class="facility-status-advice is-{{ $statusContent['state'] }}" aria-live="polite">
                <span class="material-symbols-outlined" aria-hidden="true">{{ $verificationRequest->status === 'approved' ? 'verified' : (in_array($verificationRequest->status, ['changes_required', 'rejected'], true) ? 'error' : 'info') }}</span>
                <div><strong>{{ $statusContent['advice_title'] }}</strong><p>{{ $statusContent['advice_text'] }}</p></div>
            </section>
        </div>

        <aside class="facility-status-secondary-column">
            <section class="facility-status-detail-card facility-status-summary-card" aria-labelledby="request-summary-heading">
                <header>
                    <span class="material-symbols-outlined" aria-hidden="true">assignment</span>
                    <div><h2 id="request-summary-heading">{{ __('ملخص الطلب') }}</h2></div>
                </header>
                <div class="facility-status-card-body">
                    <div class="facility-status-summary-row"><span>{{ __('المنشأة') }}</span><strong>{{ $facility->name }}</strong></div>
                    <div class="facility-status-summary-row"><span>{{ __('التخصصات') }}</span><strong>{{ $facility->specialtyAssignments->count() }}</strong></div>
                    <div class="facility-status-summary-row"><span>{{ __('الخدمات النشطة') }}</span><strong>{{ $facility->services->where('is_active', true)->count() }}</strong></div>
                    <div class="facility-status-summary-row"><span>{{ __('حالة الوثائق') }}</span><strong>{{ $statusContent['documents'] }}</strong></div>
                    <div class="facility-status-summary-row"><span>{{ __('قرار الطلب') }}</span><strong>{{ $statusContent['decision'] }}</strong></div>
                </div>
            </section>

            @if (in_array($verificationRequest->status, ['changes_required', 'rejected'], true))
                <section class="facility-status-action-card">
                    <span class="material-symbols-outlined" aria-hidden="true">edit_note</span>
                    <div><h2>{{ __('تعديل وإعادة الإرسال') }}</h2><p>{{ __('سيتم فتح مسودة جديدة مع الاحتفاظ بالبيانات والملفات السابقة.') }}</p></div>
                    <form method="POST" action="{{ route('facility.onboarding.verification.restart') }}" data-facility-ajax data-thera-confirm="{{ __('بدء تعديل الطلب؟') }}" data-thera-confirm-text="{{ __('سيتم فتح مسودة جديدة بالبيانات السابقة لتعديلها وإعادة إرسالها.') }}" data-thera-confirm-button="{{ __('نعم، بدء التعديل') }}">
                        @csrf
                        <button class="facility-primary-button" type="submit"><span class="material-symbols-outlined">edit</span>{{ __('تعديل الوثائق') }}</button>
                    </form>
                </section>
            @elseif ($verificationRequest->status === 'approved')
                <a class="facility-primary-button facility-status-dashboard-link" href="{{ route('facility.dashboard') }}"><span class="material-symbols-outlined">dashboard</span>{{ __('الانتقال إلى الرئيسية') }}</a>
            @endif
        </aside>
    </div>

    @if ($verificationHistory->count() > 1)
        <section class="facility-status-detail-card facility-request-history">
            <header><span class="material-symbols-outlined" aria-hidden="true">history</span><div><h2>{{ __('سجل طلبات الاعتماد') }}</h2></div></header>
<div class="table-responsive" tabindex="0"><table class="thera-data-table"><thead><tr><th scope="col">{{ __('المرجع') }}</th><th scope="col">{{ __('الحالة') }}</th><th scope="col">{{ __('التاريخ') }}</th></tr></thead><tbody>@foreach($verificationHistory as $historyItem)<tr><th scope="row" dir="ltr">{{ $historyItem->reference }}</th><td>{{ match ($historyItem->status) { 'approved'=>__('معتمد'),'rejected'=>__('مرفوض'),'changes_required'=>__('مطلوب استكمال'),default=>__('قيد المراجعة') } }}</td><td>{{ $historyItem->submitted_at?->translatedFormat('d F Y') }}</td></tr>@endforeach</tbody></table></div>
        </section>
    @endif
</main>
</body>
</html>
