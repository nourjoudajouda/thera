@extends('admin.layouts.app')
@section('title','تفويضات الأسرة')
@section('content')
<div class="admin-page-intro"><div><h1>تفويضات الأسرة وإثبات الولاية</h1><p>تحقق من هوية المستفيد وإثبات الولاية ونطاقها قبل الاعتماد. اعتماد العلاقة يتيح إدارة الملف والحجز وقراءة السجل ومشاركته ضمن التفويض.</p></div></div>
<section class="d-grid gap-3" aria-label="تفويضات الأسرة">
    @forelse($records as $record)
        <article class="page-card p-4">
            <header class="d-flex flex-wrap align-items-start justify-content-between gap-3 mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-1">{{ $record->patient->name }}</h2>
                    <small class="text-secondary">{{ $record->patient->reference() }}</small>
                </div>
                <span class="status-badge bg-light text-secondary">{{ ['pending'=>'بانتظار المراجعة','approved'=>'معتمد','rejected'=>'مرفوض','revoked'=>'مسحوب','expired'=>'منتهي'][$record->status] ?? $record->status }}</span>
            </header>
            <dl class="row gy-2 small mb-3">
                <div class="col-12 col-sm-4"><dt>تاريخ الميلاد</dt><dd class="mb-0">{{ $record->patient->birth_date?->format('Y-m-d') ?: '—' }}</dd></div>
                <div class="col-12 col-sm-4"><dt>مقدم الطلب</dt><dd class="mb-0">{{ $record->user->name }}</dd></div>
                <div class="col-12 col-sm-4"><dt>العلاقة</dt><dd class="mb-0">{{ $record->relationship }}</dd></div>
            </dl>
            <div class="d-flex flex-wrap align-items-center gap-2">
                <button class="admin-row-action" type="button" data-bs-toggle="modal" data-bs-target="#delegation-review-{{ $record->id }}"><span class="material-symbols-outlined" aria-hidden="true">fact_check</span>مراجعة</button>
                @if($record->proof_path)
                    <a class="btn btn-sm btn-light border" href="{{ route('admin.patient-delegations.proof',$record) }}" target="_blank" rel="noopener">عرض إثبات الولاية</a>
                @else
                    <small class="text-secondary">إثبات الولاية غير مرفق</small>
                @endif
            </div>
        </article>
    @empty
        <p class="page-card empty-state mb-0">لا توجد تفويضات للمراجعة.</p>
    @endforelse
</section>
<div class="mt-3">{{ $records->links() }}</div>
@foreach($records as $record)<div class="modal fade admin-review-modal" id="delegation-review-{{ $record->id }}" tabindex="-1" aria-labelledby="delegation-review-title-{{ $record->id }}" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><header class="modal-header"><div><h2 class="modal-title" id="delegation-review-title-{{ $record->id }}">مراجعة التفويض</h2><p>{{ $record->patient->name }} · {{ $record->user->name }}</p></div><button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button></header><div class="modal-body"><div class="table-responsive mb-3"><table class="thera-data-table"><tbody><tr><th scope="row">المستفيد</th><td>{{ $record->patient->name }} — {{ $record->patient->reference() }}</td></tr><tr><th scope="row">مقدم الطلب / العلاقة</th><td>{{ $record->user->name }} · {{ $record->relationship }}</td></tr></tbody></table></div>@if($record->proof_path)<a class="btn btn-sm btn-outline-primary mb-3" href="{{ route('admin.patient-delegations.proof',$record) }}" target="_blank" rel="noopener">عرض إثبات الولاية</a>@endif<form method="post" action="{{ route('admin.patient-delegations.update',$record) }}">@csrf @method('PATCH')<input type="hidden" name="review_modal" value="delegation-review-{{ $record->id }}"><label class="form-label small" for="delegation-reason-{{ $record->id }}">سبب القرار</label><input id="delegation-reason-{{ $record->id }}" class="form-control mb-2" name="reason" required maxlength="500"><label class="form-label small" for="delegation-expires-{{ $record->id }}">انتهاء التفويض</label><input id="delegation-expires-{{ $record->id }}" class="form-control" type="date" name="expires_at" value="{{ now()->addDays(30)->format('Y-m-d') }}"><div class="d-flex flex-wrap gap-2 mt-2">@if($record->status==='pending')<button class="btn btn-primary " name="action" value="approve">اعتماد الإثبات والتفويض</button><button class="btn btn-outline-danger " name="action" value="reject">رفض</button>@endif<button class="btn btn-outline-secondary " name="action" value="revoke">سحب التفويض</button></div></form></div><footer class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">إغلاق</button></footer></div></div></div>@endforeach
@endsection
