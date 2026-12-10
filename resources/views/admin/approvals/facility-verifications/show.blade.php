@extends('admin.layouts.app')

@section('title', 'مراجعة اعتماد المركز')

@push('styles')
<style>
    .facility-review-hero{background:linear-gradient(135deg,#132038 0%,#1d3557 72%,#064f77 100%);color:#fff;border-radius:20px;padding:24px;overflow:hidden;position:relative}.facility-review-hero::after{content:"";position:absolute;width:210px;height:210px;border-radius:50%;background:rgba(4,149,246,.16);left:-70px;top:-105px}.facility-review-hero>*{position:relative;z-index:1}.facility-review-icon{width:54px;height:54px;border-radius:16px;background:rgba(255,255,255,.12);display:inline-flex;align-items:center;justify-content:center}.review-section-header{padding:18px 20px;border-bottom:1px solid #edf1f6}.review-section-body{padding:20px}.review-data-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:0}.review-data-item{padding:14px 16px;border-bottom:1px solid #edf1f6}.review-data-item:nth-child(odd){border-left:1px solid #edf1f6}.review-data-item small{display:block;color:#94a3b8;font-size:12px;margin-bottom:5px}.review-data-item strong{color:#334155;font-size:14px}.review-document{display:grid;grid-template-columns:42px minmax(0,1fr) auto;align-items:center;gap:12px;border:1px solid #e2e8f0;border-radius:14px;padding:13px}.review-document-icon{width:42px;height:42px;border-radius:12px;background:#e8f7ff;color:#0284c7;display:flex;align-items:center;justify-content:center}.review-decision-card{position:sticky;top:84px}.review-status-line{position:relative;padding-right:25px}.review-status-line::before{content:"";position:absolute;right:5px;top:7px;width:9px;height:9px;border-radius:50%;background:#0495f6;box-shadow:0 0 0 5px rgba(4,149,246,.12)}.review-service-table td,.review-service-table th{font-size:12px}.review-history-item+ .review-history-item{border-top:1px solid #edf1f6}@media(max-width:767.98px){.review-data-grid{grid-template-columns:1fr}.review-data-item:nth-child(odd){border-left:0}.review-document{grid-template-columns:42px minmax(0,1fr)}.review-document>a{grid-column:1/-1}.facility-review-hero{padding:20px}.review-decision-card{position:static}}
</style>
@endpush

@section('content')
@php
    $isPending = $facilityVerificationRequest->status === \App\Models\FacilityVerificationRequest::STATUS_SUBMITTED;
    $statusMeta = match ($facilityVerificationRequest->status) {
        'approved' => ['معتمد', 'bg-success-subtle text-success', 'verified'],
        'changes_required' => ['مطلوب استكمال', 'bg-warning-subtle text-warning-emphasis', 'edit_document'],
        'rejected' => ['مرفوض', 'bg-danger-subtle text-danger', 'cancel'],
        default => ['قيد المراجعة', 'bg-info-subtle text-info', 'pending_actions'],
    };
    $owner = $facility->users->firstWhere('role', 'owner') ?? $facility->users->first();
@endphp

<nav class="d-flex align-items-center gap-2 small text-secondary mb-3" aria-label="مسار الصفحة">
    <a class="text-decoration-none" href="{{ route('admin.approvals.index') }}">طلبات الاعتماد</a>
    <span class="material-symbols-outlined" style="font-size:16px">chevron_left</span>
    <span>مراجعة المركز</span>
</nav>

<section class="facility-review-hero mb-4">
    <div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-4">
        <div class="d-flex align-items-center gap-3">
            <span class="facility-review-icon"><span class="material-symbols-outlined" style="font-size:29px">domain_verification</span></span>
            <div>
                <div class="small text-white-50 fw-bold mb-1">طلب اعتماد مركز طبي</div>
                <h1 class="h3 fw-bold mb-1">{{ $snapshot['name'] ?? $facility->name }}</h1>
                <div class="small text-white-50"><span dir="ltr" class="font-monospace">{{ $facilityVerificationRequest->reference }}</span> · أُرسل {{ $facilityVerificationRequest->submitted_at?->translatedFormat('d F Y، h:i A') }}</div>
            </div>
        </div>
        <span class="status-badge {{ $statusMeta[1] }} px-3 py-2"><span class="material-symbols-outlined">{{ $statusMeta[2] }}</span>{{ $statusMeta[0] }}</span>
    </div>
</section>

<div class="row g-4">
    <div class="col-xl-8">
        <div class="d-grid gap-4">
            <section class="page-card overflow-hidden">
                <header class="review-section-header d-flex align-items-center gap-3"><span class="metric-icon bg-primary-subtle text-primary"><span class="material-symbols-outlined">domain</span></span><div><h2 class="h5 fw-bold mb-1">بيانات المنشأة</h2><p class="small text-secondary mb-0">نسخة البيانات المحفوظة وقت إرسال الطلب</p></div></header>
                <div class="review-data-grid">
                    @foreach([
                        ['اسم المركز',$snapshot['name'] ?? $facility->name],
                        ['نوع المنشأة',($snapshot['type'] ?? $facility->type) === 'medical_center' ? 'مركز طبي' : ($snapshot['type'] ?? $facility->type)],
                        ['المدينة',$snapshot['city'] ?? $facility->city],
                        ['المنطقة',$snapshot['area'] ?? $facility->area],
                        ['العنوان',$snapshot['address'] ?? $facility->address],
                        ['هاتف المركز',$snapshot['phone'] ?? $facility->phone],
                        ['البريد الإلكتروني',$snapshot['email'] ?? $facility->email],
                        ['مدير الحساب',$owner?->name],
                    ] as [$label,$value])
                        <div class="review-data-item"><small>{{ $label }}</small><strong>{{ $value ?: 'غير مسجل' }}</strong></div>
                    @endforeach
                </div>
            </section>

            <section class="page-card overflow-hidden">
                <header class="review-section-header d-flex align-items-center gap-3"><span class="metric-icon bg-info-subtle text-info"><span class="material-symbols-outlined">badge</span></span><div><h2 class="h5 fw-bold mb-1">بيانات الترخيص</h2><p class="small text-secondary mb-0">تُطابق مع الوثائق الرسمية المرفوعة</p></div></header>
                <div class="review-data-grid">
                    <div class="review-data-item"><small>رقم ترخيص المنشأة</small><strong dir="ltr">{{ $facilityVerificationRequest->license_number }}</strong></div>
                    <div class="review-data-item"><small>الجهة المصدرة</small><strong>{{ $facilityVerificationRequest->license_issuer }}</strong></div>
                </div>
            </section>

            <section class="page-card overflow-hidden">
                <header class="review-section-header d-flex align-items-center justify-content-between gap-3"><div class="d-flex align-items-center gap-3"><span class="metric-icon bg-success-subtle text-success"><span class="material-symbols-outlined">folder_open</span></span><div><h2 class="h5 fw-bold mb-1">وثائق الاعتماد</h2><p class="small text-secondary mb-0">الوثائق خاصة ومتاحة للمراجعة الإدارية فقط</p></div></div><span class="status-badge bg-light text-secondary">{{ $documents->where('uploaded', true)->count() }} من {{ $documents->count() }}</span></header>
                <div class="review-section-body d-grid gap-3">
                    @foreach($documents as $document)
                        <article class="review-document">
                            <span class="review-document-icon"><span class="material-symbols-outlined">{{ $document['uploaded'] ? 'task' : 'draft' }}</span></span>
                            <div class="min-w-0"><div class="d-flex flex-wrap align-items-center gap-2"><strong class="small">{{ $document['label'] }}</strong><span class="badge {{ $document['required'] ? 'text-bg-danger' : 'text-bg-secondary' }}">{{ $document['required'] ? 'أساسي' : 'اختياري' }}</span></div><small class="d-block text-secondary mt-1 text-truncate">{{ $document['uploaded'] ? $document['original_name'].' · '.number_format(($document['size'] ?? 0) / 1024, 0).' KB' : 'لم يُرفع' }}</small></div>
                            @if($document['uploaded'])<a class="btn btn-sm btn-light border rounded-3 d-inline-flex align-items-center justify-content-center gap-1" href="{{ $document['download_url'] }}"><span class="material-symbols-outlined" style="font-size:17px">download</span>تنزيل ومراجعة</a>@endif
                        </article>
                    @endforeach
                </div>
            </section>

            <section class="page-card overflow-hidden">
                <header class="review-section-header d-flex align-items-center gap-3"><span class="metric-icon bg-primary-subtle text-primary"><span class="material-symbols-outlined">medical_services</span></span><div><h2 class="h5 fw-bold mb-1">التخصصات والخدمات</h2><p class="small text-secondary mb-0">المحتوى الذي سيظهر للمرضى بعد الاعتماد</p></div></header>
                <div class="review-section-body">
                    <div class="d-flex flex-wrap gap-2 mb-4">@forelse($snapshotSpecialties as $specialty)<span class="status-badge bg-primary-subtle text-primary">{{ $specialty['name'] }}</span>@empty<span class="text-secondary small">لا توجد تخصصات.</span>@endforelse</div>
                    <div class="table-responsive border rounded-4"><table class="table review-service-table mb-0"><thead><tr><th>الخدمة</th><th>السعر</th><th>المدة</th><th>الحالة</th></tr></thead><tbody>@forelse($snapshotServices as $service)<tr><td class="fw-bold">{{ $service['name'] }}</td><td dir="ltr">{{ rtrim(rtrim(number_format(($service['price_minor'] ?? 0) / 1000, 3, '.', ''), '0'), '.') }} {{ $service['currency'] ?? 'JOD' }}</td><td>{{ $service['duration_minutes'] }} دقيقة</td><td><span class="status-badge {{ ($service['is_active'] ?? false) ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' }}">{{ ($service['is_active'] ?? false) ? 'نشطة' : 'متوقفة' }}</span></td></tr>@empty<tr><td colspan="4" class="empty-state">لا توجد خدمات.</td></tr>@endforelse</tbody></table></div>
                </div>
            </section>
        </div>
    </div>

    <aside class="col-xl-4">
        <div class="d-grid gap-4 review-decision-card">
            <button type="button" class="admin-row-action justify-content-center p-3" data-bs-toggle="modal" data-bs-target="#facility-review-decision"><span class="material-symbols-outlined" aria-hidden="true">fact_check</span>{{ $isPending ? 'مراجعة واتخاذ القرار' : 'عرض قرار المراجعة' }}</button>

            <section class="page-card p-4">
                <h2 class="h6 fw-bold mb-3">مسار المراجعة</h2>
                <div class="d-grid gap-3"><div class="review-status-line"><strong class="d-block small">تم إرسال الطلب</strong><small class="text-secondary">{{ $facilityVerificationRequest->submitted_at?->translatedFormat('d F Y، h:i A') }}</small></div><div class="review-status-line"><strong class="d-block small">المراجعة الإدارية</strong><small class="text-secondary">{{ $isPending ? 'بانتظار قرارك' : 'اكتملت' }}</small></div></div>
            </section>

            @if($history->count() > 1)
                <section class="page-card overflow-hidden"><header class="review-section-header"><h2 class="h6 fw-bold mb-0">سجل الطلبات</h2></header>@foreach($history as $historyItem)<div class="review-history-item p-3"><div class="d-flex align-items-center justify-content-between gap-2"><span class="font-monospace small">{{ $historyItem->reference }}</span><span class="status-badge bg-light text-secondary">{{ match($historyItem->status){'approved'=>'معتمد','rejected'=>'مرفوض','changes_required'=>'استكمال',default=>'قيد المراجعة'} }}</span></div><small class="text-secondary">{{ $historyItem->submitted_at?->translatedFormat('d F Y') }}</small></div>@endforeach</section>
            @endif
        </div>
    </aside>
</div>

@if($isPending)
    @foreach([
        ['changes-required-modal','طلب استكمال من المركز','changes_required','اكتب المطلوب تعديله أو الوثائق التي يجب استبدالها.','إرسال طلب الاستكمال','btn-warning'],
        ['reject-facility-modal','رفض طلب اعتماد المركز','reject','اكتب سببًا واضحًا ومحددًا ليظهر لإدارة المركز.','تأكيد الرفض','btn-danger'],
    ] as [$modalId,$title,$decision,$placeholder,$buttonLabel,$buttonClass])
        <div class="modal fade" id="{{ $modalId }}" tabindex="-1" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><form method="POST" action="{{ route('admin.approvals.facility-verifications.update', $facilityVerificationRequest) }}" data-thera-confirm="{{ $title }}؟" data-thera-confirm-text="سيُحفظ القرار والملاحظة ويظهران للمركز مباشرة." data-thera-confirm-button="{{ $buttonLabel }}">@csrf @method('PATCH')<input type="hidden" name="decision" value="{{ $decision }}"><div class="modal-header"><h2 class="modal-title h5 fw-bold">{{ $title }}</h2><button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button></div><div class="modal-body"><label class="form-label fw-bold" for="review-note-{{ $decision }}">ملاحظة المراجعة</label><textarea class="form-control" id="review-note-{{ $decision }}" name="review_note" rows="5" maxlength="2000" required placeholder="{{ $placeholder }}"></textarea><div class="form-text mt-2">ستظهر هذه الملاحظة في صفحة حالة الاعتماد لدى المركز.</div></div><div class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">إلغاء</button><button type="submit" class="btn {{ $buttonClass }}">{{ $buttonLabel }}</button></div></form></div></div></div>
    @endforeach
@endif
@endsection

@push('review-modals')
<div class="modal fade admin-review-modal" id="facility-review-decision" tabindex="-1" aria-labelledby="facility-review-decision-title" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><header class="modal-header"><div><h2 class="modal-title" id="facility-review-decision-title">قرار مراجعة المركز</h2><p>{{ $snapshot['name'] ?? $facility->name }}</p></div><button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button></header><div class="modal-body">

                @if($isPending)
                    <p class="small text-secondary lh-lg">راجع بيانات المركز والترخيص والوثائق قبل حفظ القرار. سيظهر القرار والملاحظة للمركز مباشرة.</p>
                    <form class="mb-2" method="POST" action="{{ route('admin.approvals.facility-verifications.update', $facilityVerificationRequest) }}" data-thera-confirm="اعتماد المركز الطبي؟" data-thera-confirm-text="سيصبح المركز معتمدًا وتُفتح له ميزات اللوحة المرتبطة بالاعتماد." data-thera-confirm-button="نعم، اعتماد المركز">
                        @csrf @method('PATCH')<input type="hidden" name="decision" value="approve">
                        <button class="btn btn-success w-100 rounded-3 d-flex align-items-center justify-content-center gap-2" type="submit"><span class="material-symbols-outlined">verified</span>اعتماد المركز</button>
                    </form>
                    <button class="btn btn-warning w-100 rounded-3 mb-2 d-flex align-items-center justify-content-center gap-2" type="button" data-bs-toggle="modal" data-bs-target="#changes-required-modal"><span class="material-symbols-outlined">edit_document</span>طلب استكمال</button>
                    <button class="btn btn-outline-danger w-100 rounded-3 d-flex align-items-center justify-content-center gap-2" type="button" data-bs-toggle="modal" data-bs-target="#reject-facility-modal"><span class="material-symbols-outlined">cancel</span>رفض الطلب</button>
                @else
                    <div class="alert {{ $facilityVerificationRequest->status === 'approved' ? 'alert-success' : ($facilityVerificationRequest->status === 'changes_required' ? 'alert-warning' : 'alert-danger') }} rounded-4 mb-3"><strong>{{ $statusMeta[0] }}</strong><div class="small mt-1">تم اتخاذ القرار {{ $facilityVerificationRequest->decided_at?->diffForHumans() }} بواسطة {{ $facilityVerificationRequest->decidedBy?->name ?: 'الإدارة' }}.</div></div>
                    @if($facilityVerificationRequest->rejection_reason)<div class="border rounded-4 p-3"><div class="small text-secondary mb-1">ملاحظة المراجعة</div><p class="small fw-bold mb-0 lh-lg">{{ $facilityVerificationRequest->rejection_reason }}</p></div>@endif
                @endif
            </div><footer class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">إغلاق</button></footer></div></div></div>
@endpush
