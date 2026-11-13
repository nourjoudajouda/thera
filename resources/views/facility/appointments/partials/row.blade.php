@php
    $localStart = $appointment->starts_at->setTimezone(config('thera.schedule_timezone'));
    $rowPermissions = $permissions[$appointment->doctor_facility_id] ?? [];
    $isRescheduled = (bool) $appointment->was_rescheduled && $appointment->status === 'confirmed';
    $displayStatus = $isRescheduled ? 'rescheduled' : $appointment->status;
    $statusLabel = match ($displayStatus) { 'rescheduled' => 'أعيدت جدولته', 'confirmed' => 'مؤكد', 'cancelled' => 'ملغى', 'completed' => 'مكتمل', 'no_show' => 'لم يحضر', default => $displayStatus };
    $canEdit = in_array('update_appointments', $rowPermissions, true) && $appointment->status === 'confirmed' && ! $appointment->arrived_at && $appointment->starts_at->isFuture();
    $canCheckIn = in_array('check_in_patients', $rowPermissions, true) && $appointment->status === 'confirmed' && ! $appointment->arrived_at && $localStart->isToday();
    $canCancel = in_array('cancel_appointments', $rowPermissions, true) && $appointment->status === 'confirmed';
    $canMarkNoShow = in_array('update_appointments', $rowPermissions, true) && $appointment->status === 'confirmed' && ! $appointment->arrived_at && $appointment->ends_at->isPast();
    $dateLabel = $localStart->locale('ar')->translatedFormat('D، d M Y');
    $timeLabel = $localStart->format('H:i');
@endphp

@if($mobile)
    <article class="rs-mitem">
        <div class="rs-mtop"><div><strong class="rs-primary">{{ $appointment->patient_name }}</strong><span class="rs-secondary">#{{ $appointment->id }} · <span dir="ltr">{{ $appointment->patient_phone }}</span></span></div><span class="rs-pill {{ $displayStatus }}">{{ $statusLabel }}</span></div>
        <div class="rs-minfo"><span>{{ $appointment->doctor->name }}</span><span>• {{ $dateLabel }}</span><span dir="ltr">• {{ $timeLabel }}</span></div>
        <div class="rs-mbottom"><small>{{ $appointment->service_name }}</small>@include('facility.appointments.partials.actions')</div>
    </article>
@else
    <tr>
        <td><div class="rs-person"><span class="rs-avatar">{{ mb_substr($appointment->patient_name, 0, 1) }}</span><div><span class="rs-primary">{{ $appointment->patient_name }}</span><span class="rs-secondary">#{{ $appointment->id }} · <span dir="ltr">{{ $appointment->patient_phone }}</span></span></div></div></td>
        <td><strong class="rs-primary">{{ $appointment->doctor->name }}</strong></td>
        <td><strong class="rs-primary">{{ $dateLabel }}</strong><span class="rs-secondary" dir="ltr">{{ $timeLabel }}</span></td>
        <td><span class="rs-primary">{{ $appointment->service_name }}</span><span class="rs-secondary" dir="ltr">{{ $appointment->priceForDisplay() }} {{ $appointment->currency }}</span></td>
        <td><span class="rs-pill {{ $displayStatus }}">{{ $statusLabel }}</span>@if($appointment->arrived_at)<span class="rs-secondary">تم تسجيل الوصول</span>@endif</td>
        <td>@include('facility.appointments.partials.actions')</td>
    </tr>
@endif
