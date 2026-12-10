@extends('admin.layouts.app')
@section('title', 'طلبات الاعتماد')
@section('content')
@php($total=$verificationRequests->count()+$facilityVerificationRequests->count()+$specialties->count()+$credentials->count()+$achievements->count()+$facilityMemberships->count()+$facilityProposals->count()+$medications->count())
<div class="d-flex flex-column flex-md-row align-items-md-center justify-content-between gap-3 mb-4"><div><p class="text-primary fw-bold small mb-1">المراجعات</p><h1 class="admin-page-title h3 fw-bold mb-1">طلبات الاعتماد</h1><p class="text-secondary mb-0">راجع البيانات المهنية وطلبات المنشآت واتخذ القرار.</p></div><span class="status-badge bg-warning-subtle text-warning-emphasis px-3 py-2">{{ $total }} طلب معلق</span></div>
@if($errors->any())<div class="alert alert-danger rounded-4"><ul class="mb-0">@foreach($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul></div>@endif
<div class="thera-tabs-wrap mb-4">
    <ul class="nav thera-tabs" id="approval-tabs" role="tablist" style="--thera-tab-count:8">
        <li class="nav-item" role="presentation"><button class="nav-link active" id="verifications-tab" data-bs-toggle="pill" data-bs-target="#verifications-pane" type="button" role="tab" aria-selected="true">تحقق الأطباء</button></li>
        <li class="nav-item" role="presentation"><button class="nav-link" id="facility-verifications-tab" data-bs-toggle="pill" data-bs-target="#facility-verifications-pane" type="button" role="tab" aria-selected="false">اعتماد المراكز <span class="badge rounded-pill text-bg-light ms-1">{{ $facilityVerificationRequests->count() }}</span></button></li>
        @foreach([['specialties','التخصصات'],['credentials','المؤهلات والشهادات'],['achievements','الإنجازات'],['memberships','طلبات الانضمام'],['proposals','منشآت جديدة']] as [$id,$label])<li class="nav-item" role="presentation"><button class="nav-link" id="{{ $id }}-tab" data-bs-toggle="pill" data-bs-target="#{{ $id }}-pane" type="button" role="tab" aria-selected="false">{{ $label }}</button></li>@endforeach
        <li class="nav-item" role="presentation"><button class="nav-link" id="medications-tab" data-bs-toggle="pill" data-bs-target="#medications-pane" type="button" role="tab" aria-selected="false">تعريفات الأدوية</button></li>
    </ul>
</div>
<section class="page-card p-3 p-md-4">
    <div class="tab-content">
        <div class="tab-pane fade" id="medications-pane" role="tabpanel">
            <p class="small text-secondary">تراجع الإدارة اسم الدواء ومادته وتركيزه وشكله فقط. اعتماد تعريفه لا يُعتمد به علاج مريض أو جرعة أو وصفة.</p>
            <div class="d-grid gap-3">@forelse($medications as $item)
                <article class="approval-item"><h2 class="h6 fw-bold">{{ $item->name }}</h2><p class="small text-secondary">{{ $item->active_ingredient }} · {{ $item->strength }} · {{ $item->dosage_form }} · مقدّم من: {{ $item->doctor->name }}</p>
                    <button type="button" class="admin-row-action" data-bs-toggle="modal" data-bs-target="#medication-review-{{ $item->id }}"><span class="material-symbols-outlined" aria-hidden="true">fact_check</span>مراجعة</button>
                </article>
            @empty @include('admin.approvals.partials.empty') @endforelse</div>
        </div>
        <div class="tab-pane fade show active" id="verifications-pane" role="tabpanel"><div class="d-grid gap-3">@forelse($verificationRequests as $item)<article class="approval-item"><div class="d-flex flex-column flex-xl-row align-items-xl-center justify-content-between gap-3"><div><div class="d-flex align-items-center gap-2 mb-2"><span class="metric-icon bg-primary-subtle text-primary" style="width:38px;height:38px"><span class="material-symbols-outlined">verified_user</span></span><div><h2 class="h6 fw-bold mb-0">{{ $item->profile_snapshot['name'] ?? $item->doctor->name }}</h2><small class="text-secondary">{{ $item->profile_snapshot['professional_title'] ?? $item->doctor->professional_title ?: 'طبيب' }} · <span class="font-monospace">{{ $item->reference }}</span></small></div></div><div class="d-flex flex-wrap gap-3 small"><a class="fw-bold text-decoration-none" href="{{ route('admin.doctors.show',$item->doctor) }}">عرض ملف الطبيب</a>@foreach($item->documents ?? [] as $documentType=>$document)<a class="fw-bold text-decoration-none" href="{{ route('admin.approvals.verifications.document',[$item,$documentType]) }}"><span class="material-symbols-outlined" style="font-size:16px">download</span>{{ \App\Models\DoctorVerificationRequest::requiredDocumentLabels()[$documentType] ?? 'مستند' }}</a>@endforeach</div><div class="small text-secondary mt-2">أُرسل بتاريخ {{ $item->submitted_at?->format('Y/m/d - H:i') }}</div></div>@include('admin.approvals.partials.actions',['type'=>'doctor-verification'])</div></article>@empty @include('admin.approvals.partials.empty') @endforelse</div></div>
        <div class="tab-pane fade" id="facility-verifications-pane" role="tabpanel">
            <div class="d-grid gap-3">
                @forelse($facilityVerificationRequests as $item)
                    <article class="approval-item">
                        <div class="d-flex flex-column flex-xl-row align-items-xl-center justify-content-between gap-3">
                            <div class="d-flex align-items-start gap-3">
                                <span class="metric-icon bg-info-subtle text-info"><span class="material-symbols-outlined">domain_verification</span></span>
                                <div>
                                    <h2 class="h6 fw-bold mb-1">{{ $item->profile_snapshot['name'] ?? $item->facility->name }}</h2>
                                    <div class="small text-secondary mb-2">{{ $item->facility->city ?: 'المدينة غير محددة' }} · <span class="font-monospace">{{ $item->reference }}</span></div>
                                    <div class="d-flex flex-wrap gap-3 small text-secondary">
                                        <span><span class="material-symbols-outlined" style="font-size:16px">badge</span>{{ $item->license_number }}</span>
                                        <span><span class="material-symbols-outlined" style="font-size:16px">folder</span>{{ count($item->documents ?? []) }} وثائق</span>
                                        <span><span class="material-symbols-outlined" style="font-size:16px">schedule</span>{{ $item->submitted_at?->format('Y/m/d - H:i') }}</span>
                                    </div>
                                </div>
                            </div>
                            <a class="btn btn-thera rounded-3 px-4 d-inline-flex align-items-center justify-content-center gap-2" href="{{ route('admin.approvals.facility-verifications.show', $item) }}"><span class="material-symbols-outlined">fact_check</span>مراجعة الطلب</a>
                        </div>
                    </article>
                @empty
                    @include('admin.approvals.partials.empty')
                @endforelse
            </div>
        </div>
        <div class="tab-pane fade" id="specialties-pane" role="tabpanel"><div class="d-grid gap-3">@forelse($specialties as $item)<article class="approval-item"><div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3"><div><div class="d-flex align-items-center gap-2 mb-2"><span class="metric-icon bg-primary-subtle text-primary" style="width:38px;height:38px"><span class="material-symbols-outlined">medical_information</span></span><div><h2 class="h6 fw-bold mb-0">{{ $item->specialty->name_ar }}</h2><small class="text-secondary">{{ $item->type==='primary'?'تخصص رئيسي':'تخصص فرعي' }}</small></div></div><div class="small text-secondary">الطبيب: <a class="fw-bold text-decoration-none" href="{{ route('admin.doctors.show',$item->doctor) }}">{{ $item->doctor->name }}</a> · {{ $item->created_at->format('Y/m/d') }}</div></div>@include('admin.approvals.partials.actions',['type'=>'specialty'])</div></article>@empty @include('admin.approvals.partials.empty') @endforelse</div></div>
        <div class="tab-pane fade" id="credentials-pane" role="tabpanel"><div class="d-grid gap-3">@forelse($credentials as $item)<article class="approval-item"><div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3"><div><h2 class="h6 fw-bold mb-1">{{ $item->title }}</h2><div class="small text-secondary mb-2">{{ $item->issuer }} · {{ $item->country }} · {{ $item->issued_on->format('Y') }}</div><div class="small">الطبيب: <a class="fw-bold text-decoration-none" href="{{ route('admin.doctors.show',$item->doctor) }}">{{ $item->doctor->name }}</a> · <a class="fw-bold text-decoration-none" href="{{ route('admin.approvals.credentials.document',$item) }}"><span class="material-symbols-outlined" style="font-size:16px">download</span> ملف الإثبات</a></div></div>@include('admin.approvals.partials.actions',['type'=>'credential'])</div></article>@empty @include('admin.approvals.partials.empty') @endforelse</div></div>
        <div class="tab-pane fade" id="achievements-pane" role="tabpanel"><div class="d-grid gap-3">@forelse($achievements as $item)<article class="approval-item"><div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3"><div><h2 class="h6 fw-bold mb-1">{{ $item->title }}</h2><div class="small text-secondary mb-2">{{ $item->organization }} · {{ $item->year }}</div><div class="small">الطبيب: <a class="fw-bold text-decoration-none" href="{{ route('admin.doctors.show',$item->doctor) }}">{{ $item->doctor->name }}</a> · <a class="fw-bold text-decoration-none" href="{{ route('admin.approvals.achievements.evidence',$item) }}"><span class="material-symbols-outlined" style="font-size:16px">download</span> ملف الإثبات</a></div></div>@include('admin.approvals.partials.actions',['type'=>'achievement'])</div></article>@empty @include('admin.approvals.partials.empty') @endforelse</div></div>
        <div class="tab-pane fade" id="memberships-pane" role="tabpanel"><div class="d-grid gap-3">@forelse($facilityMemberships as $item)<article class="approval-item"><div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3"><div><h2 class="h6 fw-bold mb-1">{{ $item->facility->name }}</h2><div class="small text-secondary mb-2">{{ $item->facility->city }} · الصفة: {{ $item->role }}</div><div class="small">الطبيب: <a class="fw-bold text-decoration-none" href="{{ route('admin.doctors.show',$item->doctor) }}">{{ $item->doctor->name }}</a></div></div>@include('admin.approvals.partials.actions',['type'=>'facility-membership'])</div></article>@empty @include('admin.approvals.partials.empty') @endforelse</div></div>
        <div class="tab-pane fade" id="proposals-pane" role="tabpanel"><div class="d-grid gap-3">@forelse($facilityProposals as $item)<article class="approval-item"><div class="d-flex flex-column flex-lg-row align-items-lg-center justify-content-between gap-3"><div><h2 class="h6 fw-bold mb-1">{{ $item->name }}</h2><div class="small text-secondary mb-2">{{ $item->city }} · {{ $item->type }} · الصفة: {{ $item->role }}</div><div class="small">مقترحة من: <a class="fw-bold text-decoration-none" href="{{ route('admin.doctors.show',$item->doctor) }}">{{ $item->doctor->name }}</a></div></div>@include('admin.approvals.partials.actions',['type'=>'facility-proposal'])</div></article>@empty @include('admin.approvals.partials.empty') @endforelse</div></div>
    </div>
</section>
@foreach($medications as $item)
@push('review-modals')
<div class="modal fade admin-review-modal" id="medication-review-{{ $item->id }}" tabindex="-1" aria-labelledby="medication-title-{{ $item->id }}" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content"><header class="modal-header"><div><h2 class="modal-title" id="medication-title-{{ $item->id }}">مراجعة تعريف الدواء</h2><p>{{ $item->name }} · {{ $item->doctor->name }}</p></div><button class="btn-close m-0" type="button" data-bs-dismiss="modal" aria-label="إغلاق"></button></header><div class="modal-body"><p>{{ $item->active_ingredient }} · {{ $item->strength }} · {{ $item->dosage_form }}</p><form method="POST" action="{{ route('admin.approvals.medications.update',$item) }}" data-thera-confirm="تأكيد مراجعة تعريف الدواء؟" data-thera-confirm-text="يُحفظ قرارك مع هويتك ووقته. هذا القرار لا يعتمد وصفة طبية.">@csrf @method('PATCH')<input type="hidden" name="review_modal" value="medication-review-{{ $item->id }}">
                        <label class="form-label" for="medication-reason-{{ $item->id }}">سبب الرفض (إلزامي عند الرفض)</label><input class="form-control mb-3" id="medication-reason-{{ $item->id }}" name="rejection_reason" maxlength="2000">
                        <div class="d-flex flex-wrap gap-2"><button class="btn btn-primary" name="decision" value="approve">اعتماد التعريف</button><button class="btn btn-outline-danger" name="decision" value="reject">رفض مع السبب</button></div>
                    </form></div><footer class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">إغلاق</button></footer></div></div></div>
@endpush
@endforeach
@endsection
