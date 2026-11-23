@php
    $localStart = $appointment->starts_at->setTimezone(config('thera.schedule_timezone'));
    $localArrival = $appointment->arrived_at?->setTimezone(config('thera.schedule_timezone'));
    $permissionList = $permissions[$appointment->doctor_facility_id] ?? [];
    $canCheckIn = in_array('check_in_patients', $permissionList, true) && $appointment->reception_state === 'not_arrived' && $day->toDateString() === $today;
    $canManageQueue = in_array('manage_waiting_queue', $permissionList, true) && in_array($appointment->reception_state, ['not_arrived', 'waiting_payment', 'ready', 'called', 'late', 'departed'], true) && $day->toDateString() === $today;
    $canCall = in_array('manage_waiting_queue', $permissionList, true) && $appointment->queueState() === 'ready' && $day->toDateString() === $today;
    $stateLabels = $states;
    $paymentLabels = [
        'paid' => __('facility.reception.payments.paid'),
        'partial' => __('facility.reception.payments.partial'),
        'unpaid' => __('facility.reception.payments.unpaid'),
    ];
    $paymentStatus = $appointment->paymentStatus();
    $details = [
        'patient' => $appointment->patient_name,
        'appointment' => '#'.$appointment->id,
        'doctor' => $appointment->doctor->name,
        'service' => $appointment->service_name,
        'time' => $localStart->format('Y/m/d H:i'),
        'arrival' => $localArrival?->format('H:i') ?? __('facility.reception.no_arrival'),
        'payment' => $paymentLabels[$paymentStatus],
        'state' => $stateLabels[$appointment->reception_state] ?? $appointment->reception_state,
    ];
@endphp

@if(! $mobile)
<tr>
    <td><span class="fq-queue-order font-num">{{ $appointment->queue_order ?? __('facility.reception.automatic') }}</span></td>
    <td><div class="fq-patient"><span>{{ mb_substr($appointment->patient_name, 0, 1) }}</span><div><strong>{{ $appointment->patient_name }}</strong><small class="font-num">#{{ $appointment->id }} · <bdi dir="ltr">{{ $appointment->patient_phone }}</bdi></small></div></div></td>
    <td><strong class="fq-doctor-name">{{ $appointment->doctor->name }}</strong><small class="fq-cell-sub">{{ $appointment->doctorFacility->specialty?->nameForLocale() ?? __('facility.reception.center_doctor') }}</small></td>
    <td><time class="font-num" datetime="{{ $appointment->starts_at->toIso8601String() }}">{{ $localStart->format('H:i') }}</time><small class="fq-cell-sub">{{ $appointment->service_name }}</small></td>
    <td>@if($localArrival)<strong class="font-num fq-arrival">{{ $localArrival->format('H:i') }}</strong><small class="fq-cell-sub">{{ __('facility.reception.arrival_registered') }}</small>@else<span class="fq-dash">—</span>@endif</td>
    <td><span class="fq-badge fq-payment-{{ $paymentStatus }}">{{ $paymentLabels[$paymentStatus] }}</span><small class="fq-cell-sub font-num">{{ $appointment->paidMinor() > 0 ? App\Models\DoctorAppointment::formatMoney($appointment->paidMinor(), $appointment->currency).' '.$appointment->currency : __('facility.reception.no_collection') }}</small></td>
    <td><span class="fq-badge fq-state-{{ $appointment->reception_state }}">{{ $stateLabels[$appointment->reception_state] ?? $appointment->reception_state }}</span></td>
    <td>@include('facility.reception.partials.actions')</td>
</tr>
@else
<article class="fq-mobile-card"><header><div class="fq-patient"><span>{{ mb_substr($appointment->patient_name, 0, 1) }}</span><div><strong>{{ $appointment->patient_name }}</strong><small class="font-num">#{{ $appointment->id }}</small></div></div><span class="fq-badge fq-state-{{ $appointment->reception_state }}">{{ $stateLabels[$appointment->reception_state] ?? $appointment->reception_state }}</span></header><div class="fq-mobile-meta"><span><small>{{ __('facility.reception.columns.queue') }}</small><b class="font-num">{{ $appointment->queue_order ?? __('facility.reception.automatic') }}</b></span><span><small>{{ __('facility.reception.columns.doctor') }}</small>{{ $appointment->doctor->name }}</span><span><small>{{ __('facility.reception.columns.appointment') }}</small><b class="font-num">{{ $localStart->format('H:i') }}</b></span><span><small>{{ __('facility.reception.columns.arrival') }}</small><b class="font-num">{{ $localArrival?->format('H:i') ?? '—' }}</b></span><span><small>{{ __('facility.reception.columns.collection') }}</small>{{ $paymentLabels[$paymentStatus] }}</span></div><footer>@include('facility.reception.partials.actions')</footer></article>
@endif
