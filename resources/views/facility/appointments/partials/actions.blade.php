<div class="rs-actions">
    @if($canEdit)
        <button type="button" class="rs-btn rs-btn-small" data-appointment-edit data-facility-modal-open="facility-appointment-edit-modal" data-action="{{ route('facility.appointments.update', $appointment) }}" data-appointment="{{ $appointment->id }}" data-service="{{ $appointment->doctor_service_id }}" data-date="{{ $localStart->toDateString() }}" data-time="{{ $localStart->format('H:i') }}" data-revision="{{ $appointment->revision }}" data-name="{{ $appointment->patient_name }}" data-doctor-name="{{ $appointment->doctor->name }}" data-service-name="{{ $appointment->service_name }}" data-status-label="{{ $statusLabel }}" data-current-label="{{ $dateLabel }} · {{ $timeLabel }}" data-notes="{{ $appointment->notes }}"><span class="material-symbols-outlined">edit_calendar</span>{{ __('facility.appointments.row.reschedule') }}</button>
    @endif
    @if($canCheckIn)
        <form method="POST" action="{{ route('facility.appointments.status', $appointment) }}" data-facility-ajax data-facility-compact-action>
            @csrf @method('PATCH')<input type="hidden" name="action" value="arrived"><input type="hidden" name="revision" value="{{ $appointment->revision }}">
            <button class="rs-icon-action is-success" type="submit" title="{{ __('facility.appointments.row.check_in') }}" aria-label="{{ __('facility.appointments.row.check_in_patient', ['patient' => $appointment->patient_name]) }}"><span class="material-symbols-outlined">how_to_reg</span></button>
        </form>
    @endif
    @if($canMarkNoShow)
        <button type="button" class="rs-icon-action is-warning" data-appointment-status data-facility-modal-open="facility-appointment-status-modal" data-action="no_show" data-url="{{ route('facility.appointments.status', $appointment) }}" data-revision="{{ $appointment->revision }}" data-name="{{ $appointment->patient_name }}" title="{{ __('facility.appointments.row.no_show') }}" aria-label="{{ __('facility.appointments.row.no_show_patient', ['patient' => $appointment->patient_name]) }}"><span class="material-symbols-outlined">person_off</span></button>
    @endif
    @if($canCancel)
        <button type="button" class="rs-icon-action is-danger" data-appointment-status data-facility-modal-open="facility-appointment-status-modal" data-action="cancelled" data-url="{{ route('facility.appointments.status', $appointment) }}" data-revision="{{ $appointment->revision }}" data-name="{{ $appointment->patient_name }}" title="{{ __('facility.appointments.row.cancel') }}" aria-label="{{ __('facility.appointments.row.cancel_patient', ['patient' => $appointment->patient_name]) }}"><span class="material-symbols-outlined">event_busy</span></button>
    @endif
    @if(! $canEdit && ! $canCheckIn && ! $canMarkNoShow && ! $canCancel)<span class="rs-action-locked">{{ __('facility.appointments.row.unavailable') }}</span>@endif
</div>
