<!DOCTYPE html>
<html lang="ar" dir="rtl">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>حالة اعتماد المركز - THERA</title>
    @include('facility.partials.assets')
</head>
<body class="facility-workspace-body">
@include('facility.partials.sidebar')
@include('facility.partials.topbar')

@php
    $statusContent = match ($verificationRequest->status) {
        'approved' => [
            'title' => 'تم اعتماد المركز الطبي',
            'caption' => 'اكتملت مراجعة الطلب بنجاح وتم اعتماد المركز. يمكنك الآن الانتقال إلى لوحة تشغيل المركز وإدارة خدماته.',
            'state' => 'approved',
            'icon' => 'check_circle',
            'pill' => 'تم الاعتماد',
            'documents' => 'مقبولة',
            'decision' => 'معتمد',
            'advice_title' => 'المركز جاهز للتشغيل',
            'advice_text' => 'يمكنك الآن إدارة الأطباء والمواعيد والخدمات من لوحة المركز الطبي ضمن الصلاحيات المعتمدة.',
        ],
        'changes_required' => [
            'title' => 'الطلب بحاجة إلى استكمال',
            'caption' => 'توجد ملاحظات على الطلب. راجع تفاصيل المراجعة وحدّث الوثائق المطلوبة، ثم أعد إرسال الطلب.',
            'state' => 'changes',
            'icon' => 'edit_document',
            'pill' => 'مطلوب استكمال',
            'documents' => 'تحتاج إلى استكمال',
            'decision' => 'بانتظار إعادة التقديم',
            'advice_title' => 'الملاحظات المطلوب معالجتها',
            'advice_text' => $verificationRequest->rejection_reason ?: 'يرجى مراجعة بيانات الترخيص والوثائق المرفوعة ثم إعادة إرسال الطلب.',
        ],
        'rejected' => [
            'title' => 'لم يتم اعتماد الطلب',
            'caption' => 'اكتملت مراجعة الطلب وتعذّر اعتماده بصورته الحالية. راجع سبب القرار قبل بدء طلب جديد.',
            'state' => 'rejected',
            'icon' => 'cancel',
            'pill' => 'غير معتمد',
            'documents' => 'تمت مراجعتها',
            'decision' => 'غير معتمد',
            'advice_title' => 'تفاصيل قرار المراجعة',
            'advice_text' => $verificationRequest->rejection_reason ?: 'يرجى مراجعة بيانات الترخيص والوثائق المرفوعة قبل إعادة التقديم.',
        ],
        default => [
            'title' => 'طلب المركز قيد المراجعة',
            'caption' => 'تجري مراجعة بيانات المركز ووثائقه من فريق الاعتماد. سيظهر هنا أي قرار أو ملاحظة مرتبطة بطلبك.',
            'state' => 'review',
            'icon' => 'hourglass_top',
            'pill' => 'قيد المراجعة',
            'documents' => 'قيد المراجعة',
            'decision' => 'لم يصدر بعد',
            'advice_title' => 'ما الذي يحدث الآن؟',
            'advice_text' => 'لا يوجد إجراء مطلوب منك حاليًا. عند اكتمال المراجعة ستظهر النتيجة وأي ملاحظات مطلوبة في هذه الصفحة.',
        ],
    };
@endphp

<main class="facility-main facility-onboarding-main facility-status-page">
    <nav class="facility-breadcrumb" aria-label="مسار الصفحة">
        <a href="{{ route('facility.dashboard') }}">الرئيسية</a>
        <span class="material-symbols-outlined" aria-hidden="true">chevron_left</span>
        <strong>حالة الاعتماد</strong>
    </nav>

    @if (session('status'))
        <div class="facility-alert facility-alert-success" role="status"><span class="material-symbols-outlined">check_circle</span>{{ session('status') }}</div>
    @endif
    @if ($errors->any())
        <div class="facility-alert facility-alert-error" role="alert"><span class="material-symbols-outlined">error</span><div><strong>تعذّر إكمال العملية</strong><ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div></div>
    @endif

    <section class="facility-status-case" data-state="{{ $statusContent['state'] }}" aria-labelledby="verification-status-heading">
        <div class="facility-status-heading">
            <span class="facility-status-main-icon material-symbols-outlined" aria-hidden="true">{{ $statusContent['icon'] }}</span>
            <div class="facility-status-heading-copy">
                <span class="facility-status-eyebrow">طلب اعتماد المنشأة</span>
                <h1 id="verification-status-heading">{{ $statusContent['title'] }}</h1>
            </div>
            <span class="facility-status-pill">{{ $statusContent['pill'] }}</span>
        </div>
        <p class="facility-status-caption">{{ $statusContent['caption'] }}</p>
        <div class="facility-status-case-meta">
            <div><span>رقم الطلب</span><strong dir="ltr">{{ $verificationRequest->reference }}</strong></div>
            <div><span>نوع الطلب</span><strong>اعتماد مركز طبي</strong></div>
            <div><span>تاريخ الإرسال</span><strong>{{ $verificationRequest->submitted_at?->translatedFormat('d F Y، h:i A') ?: 'غير متوفر' }}</strong></div>
        </div>
    </section>

    <div class="facility-status-template-grid">
        <div class="facility-status-primary-column">
            <section class="facility-status-detail-card facility-status-timeline-card" aria-labelledby="approval-timeline-heading">
                <header>
                    <span class="material-symbols-outlined" aria-hidden="true">monitoring</span>
                    <div><h2 id="approval-timeline-heading">مراحل طلب الاعتماد</h2><p>يتم توثيق كل مرحلة من مراحل المراجعة.</p></div>
                </header>
                <div class="facility-status-card-body">
                    <ol class="facility-status-process">
                        <li class="is-complete">
                            <span class="material-symbols-outlined" aria-hidden="true">check</span>
                            <div><strong>إرسال طلب الاعتماد</strong><small>{{ $verificationRequest->submitted_at?->translatedFormat('d F Y، h:i A') ?: 'تم استلام الطلب' }}</small></div>
                        </li>
                        <li class="{{ $verificationRequest->status !== 'submitted' ? 'is-complete' : 'is-current' }}">
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $verificationRequest->status !== 'submitted' ? 'check' : 'search' }}</span>
                            <div><strong>مراجعة الوثائق والبيانات</strong><small>{{ $verificationRequest->status === 'submitted' ? 'الطلب في مرحلة التحقق الآن' : 'اكتملت مراجعة بيانات المركز ووثائقه' }}</small></div>
                        </li>
                        <li class="{{ $verificationRequest->status !== 'submitted' ? 'is-current' : '' }} is-{{ $statusContent['state'] }}">
                            <span class="material-symbols-outlined" aria-hidden="true">{{ $verificationRequest->status === 'approved' ? 'check' : ($verificationRequest->status === 'submitted' ? 'schedule' : 'gavel') }}</span>
                            <div><strong>قرار الاعتماد</strong><small>{{ $verificationRequest->decided_at?->translatedFormat('d F Y، h:i A') ?: 'بانتظار اكتمال المراجعة' }}</small></div>
                        </li>
                    </ol>
                </div>
            </section>

            <section class="facility-status-detail-card" aria-labelledby="request-details-heading">
                <header>
                    <span class="material-symbols-outlined" aria-hidden="true">description</span>
                    <div><h2 id="request-details-heading">تفاصيل الطلب</h2><p>آخر تحديث {{ $verificationRequest->updated_at->diffForHumans() }}</p></div>
                </header>
                <dl class="facility-status-details-grid">
                    <div><dt>رقم الطلب</dt><dd dir="ltr">{{ $verificationRequest->reference }}</dd></div>
                    <div><dt>رقم الترخيص</dt><dd dir="ltr">{{ $verificationRequest->license_number }}</dd></div>
                    <div><dt>الجهة المصدرة</dt><dd>{{ $verificationRequest->license_issuer }}</dd></div>
                    <div><dt>الوثائق المرفوعة</dt><dd>{{ count($verificationRequest->documents ?? []) }} ملفات</dd></div>
                    <div><dt>حالة الوثائق</dt><dd>{{ $statusContent['documents'] }}</dd></div>
                    <div><dt>قرار الطلب</dt><dd>{{ $statusContent['decision'] }}</dd></div>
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
                    <div><h2 id="request-summary-heading">ملخص الطلب</h2></div>
                </header>
                <div class="facility-status-card-body">
                    <div class="facility-status-summary-row"><span>المنشأة</span><strong>{{ $facility->name }}</strong></div>
                    <div class="facility-status-summary-row"><span>التخصصات</span><strong>{{ $facility->specialtyAssignments->count() }}</strong></div>
                    <div class="facility-status-summary-row"><span>الخدمات النشطة</span><strong>{{ $facility->services->where('is_active', true)->count() }}</strong></div>
                    <div class="facility-status-summary-row"><span>حالة الوثائق</span><strong>{{ $statusContent['documents'] }}</strong></div>
                    <div class="facility-status-summary-row"><span>قرار الطلب</span><strong>{{ $statusContent['decision'] }}</strong></div>
                </div>
            </section>

            @if (in_array($verificationRequest->status, ['changes_required', 'rejected'], true))
                <section class="facility-status-action-card">
                    <span class="material-symbols-outlined" aria-hidden="true">edit_note</span>
                    <div><h2>تعديل وإعادة الإرسال</h2><p>سيتم فتح مسودة جديدة مع الاحتفاظ بالبيانات والملفات السابقة.</p></div>
                    <form method="POST" action="{{ route('facility.onboarding.verification.restart') }}" data-facility-ajax data-thera-confirm="بدء تعديل الطلب؟" data-thera-confirm-text="سيتم فتح مسودة جديدة بالبيانات السابقة لتعديلها وإعادة إرسالها." data-thera-confirm-button="نعم، بدء التعديل">
                        @csrf
                        <button class="facility-primary-button" type="submit"><span class="material-symbols-outlined">edit</span>تعديل الوثائق</button>
                    </form>
                </section>
            @elseif ($verificationRequest->status === 'approved')
                <a class="facility-primary-button facility-status-dashboard-link" href="{{ route('facility.dashboard') }}"><span class="material-symbols-outlined">dashboard</span>الانتقال إلى الرئيسية</a>
            @endif
        </aside>
    </div>

    @if ($verificationHistory->count() > 1)
        <section class="facility-status-detail-card facility-request-history">
            <header><span class="material-symbols-outlined" aria-hidden="true">history</span><div><h2>سجل طلبات الاعتماد</h2></div></header>
            @foreach ($verificationHistory as $historyItem)
                <div><span dir="ltr">{{ $historyItem->reference }}</span><strong>{{ match ($historyItem->status) { 'approved' => 'معتمد', 'rejected' => 'مرفوض', 'changes_required' => 'مطلوب استكمال', default => 'قيد المراجعة' } }}</strong><small>{{ $historyItem->submitted_at?->translatedFormat('d F Y') }}</small></div>
            @endforeach
        </section>
    @endif
</main>
</body>
</html>
