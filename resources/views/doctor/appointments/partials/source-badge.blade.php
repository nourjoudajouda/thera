@php
    $appointmentFacility = $appointment->doctorFacility?->facility;
    $appointmentFacilityLabel = match($appointmentFacility?->type) {
        'clinic' => 'عيادتي',
        'medical_center' => 'المركز',
        'hospital' => 'المستشفى',
        default => 'المنشأة',
    };
    $appointmentFacilityIcon = match($appointmentFacility?->type) {
        'clinic' => 'home_health',
        'hospital' => 'local_hospital',
        default => 'domain',
    };
    $appointmentFacilityTone = $appointmentFacility?->type === 'clinic' ? 'clinic' : 'center';
@endphp
@if($appointmentFacility)
    <span class="appointment-status appointment-location appointment-location-{{ $appointmentFacilityTone }}" title="جهة تقديم الموعد: {{ $appointmentFacilityLabel }} — {{ $appointmentFacility->name }}"><span class="material-symbols-outlined" aria-hidden="true">{{ $appointmentFacilityIcon }}</span>{{ $appointmentFacilityLabel }} · {{ $appointmentFacility->name }}</span>
@endif
@if($appointment->source === App\Models\DoctorAppointment::SOURCE_FACILITY)
    <span class="appointment-status appointment-source-facility" title="أنشئ هذا الموعد من لوحة {{ $appointmentFacilityLabel }}"><span class="material-symbols-outlined" aria-hidden="true">add_business</span>أُضيف من لوحة {{ $appointmentFacilityLabel }}</span>
@elseif($appointment->source === App\Models\DoctorAppointment::SOURCE_PATIENT_APP)
    <span class="appointment-status appointment-source-app" title="حجزه المريض من تطبيق THERA"><span class="material-symbols-outlined" aria-hidden="true">smartphone</span>من تطبيق المريض</span>
@endif
@if($appointment->is_test)
    <span class="appointment-status" title="موعد للتجربة ولا يمثل تحصيلًا حقيقيًا">تجريبي</span>
@endif
@if($appointment->doctor_facility_id)
    <a href="{{ route('doctor.facilities.check-in', $appointment->doctorFacility->facility_id) }}" target="_blank" rel="noopener">QR المنشأة</a>
@endif
