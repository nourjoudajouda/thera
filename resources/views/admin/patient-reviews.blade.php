@extends('admin.layouts.app')
@section('title','مراجعة تقييمات المرضى')
@section('content')
<nav class="d-flex gap-2 mb-3" aria-label="نوع التقييم">
    <a class="btn {{ $facilityReviews ? 'btn-light' : 'btn-primary' }}" href="{{ route('admin.patient-reviews.index') }}">تقييمات الأطباء</a>
    <a class="btn {{ $facilityReviews ? 'btn-primary' : 'btn-light' }}" href="{{ route('admin.patient-reviews.index', ['target' => 'facility']) }}">تقييمات المراكز</a>
</nav>
<div class="admin-page-intro"><div><h1>مراجعة تقييمات المرضى</h1><p>راجع المحتوى قبل نشره، بما يشمل المعلومات الشخصية أو السريرية التي قد يذكرها المريض.</p></div></div>
<section class="d-grid gap-3" aria-label="تقييمات المرضى">
    @forelse($records as $record)
        <article class="page-card p-4">
            <header class="d-flex flex-wrap align-items-start justify-content-between gap-3">
                <div>
                    <h2 class="h6 fw-bold mb-2">{{ ($facilityReviews ? $record->facility : $record->doctor)->name }}</h2>
                    <span class="text-nowrap" dir="ltr">{{ $record->rating }} / 5</span>
                    <span class="status-badge bg-light text-secondary">{{ ['pending'=>'بانتظار المراجعة','approved'=>'معتمد','rejected'=>'مرفوض'][$record->status] ?? $record->status }}</span>
                </div>
                <button class="admin-row-action" type="button" data-bs-toggle="modal" data-bs-target="#patient-review-{{ $record->id }}"><span class="material-symbols-outlined" aria-hidden="true">fact_check</span>مراجعة</button>
            </header>
            <p class="mt-3 mb-0 text-break">{{ $record->comment }}</p>
        </article>
    @empty
        <p class="page-card empty-state mb-0">لا توجد تقييمات للمراجعة.</p>
    @endforelse
</section>
<div class="mt-3">{{ $records->links() }}</div>
@foreach($records as $record)<div class="modal fade admin-review-modal" id="patient-review-{{ $record->id }}" tabindex="-1" aria-labelledby="patient-review-title-{{ $record->id }}" aria-hidden="true"><div class="modal-dialog modal-dialog-centered modal-dialog-scrollable"><div class="modal-content"><header class="modal-header"><div><h2 class="modal-title" id="patient-review-title-{{ $record->id }}">مراجعة التقييم</h2><p>{{ ($facilityReviews ? $record->facility : $record->doctor)->name }} · {{ $record->rating }} / 5</p></div><button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button></header><div class="modal-body"><p class="admin-review-comment">{{ $record->comment }}</p><form method="post" action="{{ route($facilityReviews ? 'admin.facility-reviews.update' : 'admin.patient-reviews.update',$record) }}">@csrf @method('PATCH')<input type="hidden" name="review_modal" value="patient-review-{{ $record->id }}"><label class="form-label small" for="review-reason-{{ $record->id }}">سبب القرار</label><input id="review-reason-{{ $record->id }}" class="form-control mb-2" name="reason" required maxlength="500"><div class="d-flex gap-2"><button class="btn btn-primary " name="status" value="approved">اعتماد للنشر</button><button class="btn btn-outline-danger " name="status" value="rejected">رفض</button></div></form></div><footer class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">إغلاق</button></footer></div></div></div>@endforeach
@endsection
