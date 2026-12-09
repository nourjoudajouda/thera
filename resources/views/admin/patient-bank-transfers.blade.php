@extends('admin.layouts.app')
@section('title', 'مراجعة حوالات المرضى')
@section('content')
<div class="admin-page-intro"><div><h1>مراجعة حوالات المرضى</h1><p>راجع وصول المبلغ إلى حساب ثيرا قبل الاعتماد. رفع المرفق وحده لا يثبت التحصيل.</p></div></div>
<section class="admin-panel overflow-hidden">
    <form method="get" class="admin-table-filters"><label for="transfer-status" class="form-label">حالة المراجعة</label><div class="d-flex gap-2"><select class="form-select" name="status" id="transfer-status">@foreach(['pending'=>'بانتظار المراجعة','approved'=>'معتمدة','rejected'=>'مرفوضة','cancelled'=>'حوالات المواعيد الملغاة','all'=>'جميع الحوالات'] as $value=>$label)<option value="{{ $value }}" @selected($status===$value)>{{ $label }}</option>@endforeach</select><button class="admin-filter-refresh" type="submit" aria-label="تحديث الحوالات" title="تحديث الحوالات"><span class="material-symbols-outlined" aria-hidden="true">refresh</span></button></div></form>
    <div class="table-responsive" tabindex="0" role="region" aria-label="حوالات المرضى">
        <table class="table mb-0 admin-transfers-table">
            <thead><tr><th scope="col">الحوالة / الموعد</th><th scope="col">المريض والطبيب</th><th scope="col"><span class="admin-stack-heading">المبلغ<small>مرجع الحوالة</small></span></th><th scope="col"><span class="admin-stack-heading">الموعد<small>مهلة المراجعة</small></span></th><th scope="col">الحالة</th><th scope="col">المرفق</th><th scope="col">الإجراء</th></tr></thead>
            <tbody>
            @forelse($records as $record)
                @php($appointment = $record->doctorAppointment)
                @php($cannotApprove = $record->review_expires_at->isPast() || !in_array($appointment->status, ['pending_payment','confirmed','completed']))
                <tr>
                    <td>
                        <strong>#{{ $record->id }}</strong><small class="d-block text-secondary">موعد #{{ $appointment->id }}</small>
                        @if($appointment->status === 'cancelled')<span class="status-badge bg-danger-subtle text-danger mt-2">موعد ملغى</span>@endif
                        @if($appointment->is_test)<span class="status-badge bg-warning-subtle text-warning-emphasis mt-2">بيانات تجريبية</span>@endif
                    </td>
                    <td><strong>{{ $appointment->patient_name }}</strong><small class="d-block text-secondary">{{ $appointment->doctor->name }}</small><small class="d-block text-secondary">{{ $appointment->doctorFacility->facility->name }}</small></td>
                    <td><div class="admin-stacked-cell"><strong class="text-nowrap" dir="ltr">{{ App\Models\DoctorAppointment::formatMoney($record->amount_minor, $record->currency) }} {{ $record->currency }}</strong><small class="text-secondary text-break" dir="auto">{{ $record->reference ?: 'غير مرفق' }}</small></div></td>
                    <td><div class="admin-stacked-cell"><time class="text-nowrap" dir="ltr">{{ $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</time><small class="text-secondary">مهلة المراجعة</small><time class="text-nowrap" dir="ltr">{{ $record->review_expires_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</time></div></td>
                    <td><span class="status-badge {{ match($record->status) { 'approved'=>'bg-success-subtle text-success', 'rejected'=>'bg-danger-subtle text-danger', default=>'bg-warning-subtle text-warning-emphasis' } }}">{{ ['pending'=>'بانتظار المراجعة','approved'=>'معتمدة','rejected'=>'مرفوضة'][$record->status] }}</span></td>
                    <td><a class="btn btn-sm btn-light border text-nowrap" href="{{ route('admin.patient-bank-transfers.proof', $record) }}" target="_blank" rel="noopener">عرض مرفق الحوالة</a></td>
                    <td><button type="button" class="admin-row-action" data-bs-toggle="modal" data-bs-target="#transfer-review-{{ $record->id }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $record->status === 'pending' ? 'fact_check' : 'visibility' }}</span>{{ $record->status === 'pending' ? 'مراجعة' : 'عرض القرار' }}</button></td>
                </tr>
            @empty<tr><td colspan="7" class="empty-state">لا توجد حوالات ضمن الحالة المختارة.</td></tr>@endforelse
            </tbody>
        </table>
    </div>
</section>
<footer class="admin-table-footer"><span>عرض {{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} من {{ $records->total() }} حوالة</span>{{ $records->links() }}</footer>

@foreach($records as $record)
    @php($appointment = $record->doctorAppointment)
    @php($cannotApprove = $record->review_expires_at->isPast() || !in_array($appointment->status, ['pending_payment','confirmed','completed']))
    <div class="modal fade admin-review-modal" id="transfer-review-{{ $record->id }}" tabindex="-1" aria-labelledby="transfer-title-{{ $record->id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
            <header class="modal-header"><div><h2 class="modal-title" id="transfer-title-{{ $record->id }}">{{ $record->status === 'pending' ? 'مراجعة الحوالة' : 'تفاصيل قرار الحوالة' }} #{{ $record->id }}</h2><p>{{ $appointment->patient_name }} · موعد #{{ $appointment->id }} · {{ $appointment->doctor->name }}</p></div><button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button></header>
            <div class="modal-body">
                @if($appointment->is_test)<div class="alert alert-warning small">حوالة لبيانات تجريبية؛ اعتمادها لا يسجل تحصيلًا حقيقيًا.</div>@endif
                @if($appointment->status === 'cancelled')
                    <div class="alert alert-warning small">الموعد ملغى. إلغاء الموعد لا ينفذ استردادًا ماليًا. تابع الدفعة يدويًا وفق السياسة المعتمدة.</div>
                    @if($appointment->latestChange?->reason)<p class="small">سبب الإلغاء: {{ $appointment->latestChange->reason }}</p>@endif
                    @if($record->status === 'approved')
                        <form method="post" action="{{ route('admin.patient-refunds.store') }}" class="mb-3">
                            @csrf
                            <input type="hidden" name="transfer_id" value="{{ $record->id }}"><input type="hidden" name="request_key" value="{{ (string) Illuminate\Support\Str::uuid() }}"><input type="hidden" name="reason" value="مراجعة إدارية لحوالة موعد ملغى">
                            @if($record->refund_can_request)<button class="btn btn-outline-primary" type="submit">فتح طلب استرداد</button>@endif
                            <a class="btn btn-light border" href="{{ route('admin.patient-refunds.index', ['status' => 'all']) }}">متابعة الاستردادات</a>
                        </form>
                    @endif
                @endif
                <div class="table-responsive"><table class="thera-data-table"><tbody>
                    <tr><th scope="row">المبلغ المطلوب</th><td dir="ltr">{{ App\Models\DoctorAppointment::formatMoney($record->amount_minor, $record->currency) }} {{ $record->currency }}</td></tr>
                    <tr><th scope="row">مرجع الحوالة</th><td class="text-break">{{ $record->reference ?: 'غير مرفق' }}</td></tr>
                    <tr><th scope="row">المنشأة</th><td>{{ $appointment->doctorFacility->facility->name }}</td></tr>
                    <tr><th scope="row">موعد الزيارة</th><td dir="ltr">{{ $appointment->starts_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</td></tr>
                    <tr><th scope="row">مهلة المراجعة</th><td dir="ltr">{{ $record->review_expires_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</td></tr>
                </tbody></table></div>
                <a class="btn btn-outline-primary btn-sm mt-3" href="{{ route('admin.patient-bank-transfers.proof', $record) }}" target="_blank" rel="noopener"><span class="material-symbols-outlined" aria-hidden="true">attach_file</span>عرض مرفق الحوالة</a>
                @if($record->status === 'pending')
                    @if($cannotApprove)<div class="alert alert-danger small mt-3">انتهت مهلة الاعتماد أو لم يعد الحجز صالحًا. إذا وصل مبلغ إلى البنك، تابع المراجعة المالية يدويًا؛ لا يوجد استرداد تلقائي.</div>@endif
                    <form id="transfer-decision-{{ $record->id }}" method="post" action="{{ route('admin.patient-bank-transfers.update', $record) }}" class="mt-4">@csrf @method('PATCH')<input type="hidden" name="review_modal" value="transfer-review-{{ $record->id }}"><label for="reason-{{ $record->id }}" class="form-label">سبب القرار <span class="text-danger">*</span></label><textarea class="form-control" id="reason-{{ $record->id }}" name="reason" rows="3" required maxlength="500" placeholder="اكتب نتيجة مطابقة الحوالة مع كشف حساب ثيرا أو سبب الرفض">{{ old('review_modal') === 'transfer-review-'.$record->id ? old('reason') : '' }}</textarea><p class="form-text mb-0">راجع وصول المبلغ إلى حساب ثيرا قبل الاعتماد. رفع المرفق وحده لا يثبت التحصيل.</p></form>
                @else<div class="admin-review-result mt-4"><strong>سبب القرار</strong><p>{{ $record->review_reason }}</p><small>الحالة: {{ $record->status === 'approved' ? 'معتمدة' : 'مرفوضة' }} · {{ $record->reviewed_at?->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</small></div>@endif
            </div>
            <footer class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">إغلاق</button>@if($record->status === 'pending')<button form="transfer-decision-{{ $record->id }}" class="btn btn-outline-danger" name="action" value="reject" type="submit">رفض الحوالة</button><button form="transfer-decision-{{ $record->id }}" class="btn btn-primary" name="action" value="approve" type="submit" @disabled($cannotApprove)>اعتماد وصول الحوالة</button>@endif</footer>
        </div></div>
    </div>
@endforeach
@endsection
