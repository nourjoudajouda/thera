@extends('admin.layouts.app')
@section('title', 'استردادات المرضى')
@section('content')
<div class="admin-page-intro"><div><h1>استردادات المرضى</h1><p>قرار الاسترداد مستقل عن إلغاء الموعد. وثّق التحويل للمريض بعد تنفيذه خارج النظام.</p></div></div>
<section class="admin-panel overflow-hidden">
    <form method="get" class="admin-table-filters">
        <label for="refund-status" class="form-label">حالة الاسترداد</label>
        <div class="d-flex gap-2"><select class="form-select" name="status" id="refund-status">
            @foreach(App\Models\PatientRefund::STATUSES + ['all' => 'جميع الاستردادات'] as $value => $label)
                <option value="{{ $value }}" @selected($status === $value)>{{ $label }}</option>
            @endforeach
        </select><button class="admin-filter-refresh" type="submit" aria-label="تحديث الاستردادات" title="تحديث الاستردادات"><span class="material-symbols-outlined" aria-hidden="true">refresh</span></button></div>
    </form>
    <div class="table-responsive" tabindex="0" role="region" aria-label="استردادات المرضى">
        <table class="table mb-0 admin-transfers-table">
            <thead><tr><th scope="col">الطلب / الحوالة</th><th scope="col">المريض والطبيب</th><th scope="col">المبلغ</th><th scope="col">الحالة</th><th scope="col">آخر تحديث</th><th scope="col">الإجراء</th></tr></thead>
            <tbody>
            @forelse($records as $record)
                @php($appointment = $record->bankTransfer->doctorAppointment)
                <tr>
                    <td><strong>#{{ $record->id }}</strong><small class="d-block text-secondary">حوالة #{{ $record->patient_bank_transfer_id }} · موعد #{{ $appointment->id }}</small>@if($appointment->is_test)<span class="status-badge bg-warning-subtle text-warning-emphasis">بيانات تجريبية</span>@endif</td>
                    <td><strong>{{ $appointment->patient_name }}</strong><small class="d-block text-secondary">{{ $appointment->doctor->name }}</small><small class="d-block text-secondary">{{ $appointment->doctorFacility->facility->name }}</small></td>
                    <td dir="ltr">{{ App\Models\DoctorAppointment::formatMoney($record->amount_minor, $record->currency) }} {{ $record->currency }}</td>
                    <td><span class="status-badge {{ match($record->status) { 'completed' => 'bg-success-subtle text-success', 'rejected' => 'bg-danger-subtle text-danger', default => 'bg-warning-subtle text-warning-emphasis' } }}">{{ App\Models\PatientRefund::STATUSES[$record->status] }}</span></td>
                    <td dir="ltr">{{ $record->updated_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</td>
                    <td><button class="admin-row-action" type="button" data-bs-toggle="modal" data-bs-target="#refund-review-{{ $record->id }}"><span class="material-symbols-outlined" aria-hidden="true">fact_check</span>متابعة الاسترداد</button></td>
                </tr>
            @empty
                <tr><td colspan="6" class="empty-state">لا توجد طلبات ضمن الحالة المختارة. افتح طلبًا من حوالات المواعيد الملغاة أو من تطبيق المريض.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>
<footer class="admin-table-footer"><span>عرض {{ $records->firstItem() ?? 0 }}–{{ $records->lastItem() ?? 0 }} من {{ $records->total() }} طلب</span>{{ $records->links() }}</footer>
@foreach($records as $record)
    @php($appointment = $record->bankTransfer->doctorAppointment)
    <div class="modal fade admin-review-modal" id="refund-review-{{ $record->id }}" tabindex="-1" aria-labelledby="refund-title-{{ $record->id }}" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable modal-lg"><div class="modal-content">
            <header class="modal-header"><div><h2 class="modal-title" id="refund-title-{{ $record->id }}">متابعة الاسترداد #{{ $record->id }}</h2><p>{{ $appointment->patient_name }} · حوالة #{{ $record->patient_bank_transfer_id }}</p></div><button type="button" class="btn-close m-0" data-bs-dismiss="modal" aria-label="إغلاق"></button></header>
            <div class="modal-body">
                @if($appointment->is_test)<div class="alert alert-warning small">استرداد تجريبي؛ لا يمثل تحويل أموال حقيقيًا ولا ينشئ قيد تحصيل إنتاجي.</div>@endif
                <div class="table-responsive"><table class="thera-data-table"><tbody>
                    <tr><th scope="row">الحالة</th><td>{{ App\Models\PatientRefund::STATUSES[$record->status] }}</td></tr>
                    <tr><th scope="row">المبلغ</th><td dir="ltr">{{ App\Models\DoctorAppointment::formatMoney($record->amount_minor, $record->currency) }} {{ $record->currency }}</td></tr>
                    <tr><th scope="row">سبب الطلب</th><td>{{ $record->reason }}</td></tr>
                    @if($record->review_reason)<tr><th scope="row">سبب القرار</th><td>{{ $record->review_reason }}</td></tr>@endif
                    @if($record->reference)<tr><th scope="row">مرجع الاسترداد</th><td>{{ $record->reference }}</td></tr>@endif
                    @if($record->completed_at)<tr><th scope="row">وقت توثيق التحويل</th><td dir="ltr">{{ $record->completed_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</td></tr>@endif
                </tbody></table></div>
                @if($record->status === 'pending')
                    <div class="alert alert-info small mt-3">حدّد المبلغ وفق السياسة المعتمدة مع سبب واضح. الاعتماد وحده لا يعني أن المبلغ حُوّل للمريض.</div>
                    <form id="refund-decision-{{ $record->id }}" method="post" action="{{ route('admin.patient-refunds.update', $record) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="review_modal" value="refund-review-{{ $record->id }}"><input type="hidden" name="revision" value="{{ $record->revision }}">
                        <label class="form-label" for="refund-amount-{{ $record->id }}">مبلغ الاسترداد ({{ $record->currency }})</label>
                        <input class="form-control mb-3" dir="ltr" inputmode="decimal" type="text" id="refund-amount-{{ $record->id }}" name="amount" value="{{ old('review_modal') === 'refund-review-'.$record->id ? old('amount') : App\Models\DoctorAppointment::formatMoney($record->amount_minor, $record->currency) }}">
                        <label class="form-label" for="refund-reason-{{ $record->id }}">سبب القرار *</label>
                        <textarea class="form-control" name="reason" id="refund-reason-{{ $record->id }}" rows="3" maxlength="500" required>{{ old('review_modal') === 'refund-review-'.$record->id ? old('reason') : '' }}</textarea>
                    </form>
                @elseif($record->status === 'approved')
                    <div class="alert alert-warning small mt-3">نفّذ التحويل خارج النظام أولًا، ثم أرفق الإثبات. لا يرسل هذا النموذج أموالًا من حساب ثيرا.</div>
                    <form id="refund-complete-{{ $record->id }}" method="post" enctype="multipart/form-data" action="{{ route('admin.patient-refunds.update', $record) }}">
                        @csrf @method('PATCH')
                        <input type="hidden" name="review_modal" value="refund-review-{{ $record->id }}"><input type="hidden" name="revision" value="{{ $record->revision }}"><input type="hidden" name="action" value="complete"><input type="hidden" name="request_key" value="{{ old('review_modal') === 'refund-review-'.$record->id ? old('request_key') : (string) Illuminate\Support\Str::uuid() }}">
                        <label class="form-label" for="refund-reference-{{ $record->id }}">مرجع التحويل *</label><input class="form-control mb-3" name="reference" id="refund-reference-{{ $record->id }}" maxlength="100" value="{{ old('review_modal') === 'refund-review-'.$record->id ? old('reference') : '' }}" required>
                        <label class="form-label" for="refund-proof-{{ $record->id }}">إثبات التحويل (JPG، PNG أو PDF حتى 5 MB) *</label><input class="form-control mb-3" type="file" name="proof" id="refund-proof-{{ $record->id }}" accept="image/jpeg,image/png,application/pdf" required>
                        <div class="form-check"><input class="form-check-input" type="checkbox" name="transferred" id="refund-transferred-{{ $record->id }}" value="1" required><label class="form-check-label" for="refund-transferred-{{ $record->id }}">أؤكد تنفيذ التحويل للمريض ومطابقة المبلغ والإثبات.</label></div>
                    </form>
                @elseif($record->status === 'completed')
                    <a class="btn btn-outline-primary mt-3" href="{{ route('admin.patient-refunds.proof', $record) }}" target="_blank" rel="noopener">عرض إثبات الاسترداد</a>
                @endif
            </div>
            <footer class="modal-footer"><button type="button" class="btn btn-light border" data-bs-dismiss="modal">إغلاق</button>
                @if($record->status === 'pending')
                    <button class="btn btn-outline-danger" form="refund-decision-{{ $record->id }}" name="action" value="reject" type="submit">رفض مع السبب</button><button class="btn btn-primary" form="refund-decision-{{ $record->id }}" name="action" value="approve" type="submit">اعتماد المبلغ</button>
                @elseif($record->status === 'approved')
                    <button class="btn btn-primary" form="refund-complete-{{ $record->id }}" type="submit">توثيق التحويل وإتمام الاسترداد</button>
                @endif
            </footer>
        </div></div>
    </div>
@endforeach
@endsection
