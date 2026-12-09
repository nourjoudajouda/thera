<button class="admin-row-action" type="button" data-bs-toggle="modal" data-bs-target="#review-{{ $type }}-{{ $item->id }}"><span class="material-symbols-outlined" aria-hidden="true">fact_check</span>مراجعة</button>
@push('review-modals')
<div class="modal fade admin-review-modal" id="review-{{ $type }}-{{ $item->id }}" tabindex="-1" aria-labelledby="review-title-{{ $type }}-{{ $item->id }}" aria-hidden="true"><div class="modal-dialog modal-dialog-centered"><div class="modal-content">
    <header class="modal-header"><div><h2 class="modal-title" id="review-title-{{ $type }}-{{ $item->id }}">قرار مراجعة الطلب</h2><p>راجع البيانات والمرفقات قبل حفظ القرار.</p></div><button class="btn-close m-0" type="button" data-bs-dismiss="modal" aria-label="إغلاق"></button></header>
    <div class="modal-body"><p class="fw-bold">{{ $item->doctor->name }}</p>
        @if($type === 'doctor-verification') @include('admin.approvals.partials.verification-snapshot') @endif
        <form id="decision-{{ $type }}-{{ $item->id }}" method="POST" action="{{ route('admin.approvals.update', ['type'=>$type,'id'=>$item->id]) }}">@csrf @method('PATCH')<input type="hidden" name="review_modal" value="review-{{ $type }}-{{ $item->id }}"><label class="form-label" for="reason-{{ $type }}-{{ $item->id }}">سبب الرفض (إلزامي عند الرفض)</label><textarea class="form-control" id="reason-{{ $type }}-{{ $item->id }}" name="rejection_reason" rows="4" maxlength="1000" required>{{ old('review_modal') === 'review-'.$type.'-'.$item->id ? old('rejection_reason') : '' }}</textarea><div class="form-text">سيظهر سبب الرفض للطبيب في ملفه المهني.</div></form>
    </div>
    <footer class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">إغلاق</button><button form="decision-{{ $type }}-{{ $item->id }}" class="btn btn-outline-danger" type="submit" name="decision" value="reject">رفض الطلب</button><button form="decision-{{ $type }}-{{ $item->id }}" class="btn btn-primary" type="submit" name="decision" value="approve" formnovalidate>اعتماد الطلب</button></footer>
</div></div></div>
@endpush
