@unless ($canActivateServices)
    <div class="facility-membership-note" role="note">
        <span class="material-symbols-outlined">info</span>
        <p>{{ __('facility_doctors.working_hours_can_be_prepared_and_saved') }}</p>
    </div>
@endunless

@if ($membership->services->isEmpty())
    <div class="facility-alert facility-alert-error" role="alert">
        <span class="material-symbols-outlined">medical_services</span>
        <div>
            <strong>{{ __('facility_doctors.link_at_least_one_service_before_configuring') }}</strong>
            <p>{{ __('facility_doctors.each_working_period_must_be_linked_to') }}</p>
            <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'services']) }}">{{ __('facility_doctors.go_to_services_and_prices') }}</a>
        </div>
    </div>
@endif

<section class="facility-schedule-summary" aria-label="{{ __('facility_doctors.doctor_schedule_summary') }}">
    <article><span class="material-symbols-outlined">calendar_month</span><div><strong id="facility-schedule-days">{{ $scheduleSummary['days'] }}</strong><b>{{ __('facility_doctors.working_days') }}</b></div></article>
    <article><span class="material-symbols-outlined">schedule</span><div><strong id="facility-schedule-hours">{{ $scheduleSummary['hours'] }}</strong><b>{{ __('facility_doctors.weekly_hours') }}</b></div></article>
    <article><span class="material-symbols-outlined">coffee</span><div><strong id="facility-schedule-breaks-count">{{ $scheduleSummary['breaks'] }}</strong><b>{{ __('facility_doctors.break_periods') }}</b></div></article>
    <article><span class="material-symbols-outlined">event_busy</span><div><strong>{{ $scheduleSummary['exceptions'] }}</strong><b>{{ __('facility_doctors.upcoming_exceptions') }}</b></div></article>
</section>

@if ($canEditSchedule)
<section class="facility-panel facility-schedule-exceptions-panel" aria-labelledby="schedule-impact-title">
    <header class="facility-membership-panel-head">
        <div><span class="material-symbols-outlined">event_busy</span><div>
            <h2 id="schedule-impact-title">{{ __('المواعيد المتأثرة بالدوام والإجازات') }} ({{ $scheduleImpact->count() }})</h2>
            <p>{{ __('تُحدّث القائمة بعد حفظ الجدول أو الإجازة. عالج كل حجز بإعادة الجدولة أو الإلغاء مع توثيق السبب.') }}</p>
        </div></div>
    </header>
    <div class="facility-membership-note"><span class="material-symbols-outlined">payments</span><p>{{ __('إعادة الجدولة تحتفظ بالخدمة والسعر والتحصيل. إلغاء موعد مدفوع يحتفظ بالقيود المالية ويتطلب مراجعة المبلغ لدى التحصيل؛ لا يعني الإلغاء تنفيذ استرداد.') }}</p></div>
    @forelse ($scheduleImpact as $affected)
        @php
            $affectedAppointment = $affected['appointment'];
            $canResolve = ! $affectedAppointment->arrived_at && ! $affectedAppointment->visit && $affectedAppointment->starts_at->isFuture();
        @endphp
        <section class="facility-schedule-special-card">
            <header><strong>{{ $affectedAppointment->patient_name }} · #{{ $affectedAppointment->id }}</strong><span dir="ltr">{{ $affectedAppointment->starts_at->setTimezone(config('thera.schedule_timezone'))->format('Y/m/d H:i') }}</span></header>
            <p>{{ $affectedAppointment->service_name }} — {{ $affected['reason'] }}</p>
            <p>{{ __('المدفوع') }}: <strong dir="ltr">{{ App\Models\DoctorAppointment::formatMoney($affectedAppointment->paidMinor(), $affectedAppointment->currency) }} {{ $affectedAppointment->currency }}</strong> · {{ __('المتبقي') }}: <strong dir="ltr">{{ App\Models\DoctorAppointment::formatMoney($affectedAppointment->remainingMinor(), $affectedAppointment->currency) }} {{ $affectedAppointment->currency }}</strong></p>
            @if ($canResolve)
            <form method="POST" action="{{ route('facility.doctors.schedule.appointments.resolve', [$membership, $affectedAppointment]) }}" data-facility-ajax data-schedule-resolution data-availability-url="{{ route('facility.appointments.availability') }}" data-service="{{ $affectedAppointment->doctor_service_id }}" data-appointment="{{ $affectedAppointment->id }}">
                @csrf
                <input type="hidden" name="revision" value="{{ $affectedAppointment->revision }}">
                <input type="hidden" name="schedule_revision" value="{{ $membership->schedule->revision }}">
                <div class="facility-form-grid">
                    <div><label for="resolution-action-{{ $affectedAppointment->id }}">{{ __('الإجراء') }}</label><select id="resolution-action-{{ $affectedAppointment->id }}" name="action" data-select2="off"><option value="rescheduled">{{ __('إعادة الجدولة') }}</option><option value="cancelled">{{ __('إلغاء موثّق') }}</option></select></div>
                    <div data-resolution-date><label for="resolution-date-{{ $affectedAppointment->id }}">{{ __('التاريخ الجديد') }}</label><input id="resolution-date-{{ $affectedAppointment->id }}" type="date" name="date" min="{{ $today }}" max="{{ $maxScheduleDate }}" required></div>
                    <div data-resolution-time><label for="resolution-time-{{ $affectedAppointment->id }}">{{ __('الوقت المتاح') }}</label><select id="resolution-time-{{ $affectedAppointment->id }}" name="time" required data-select2="off"><option value="">{{ __('اختر التاريخ أولًا') }}</option></select><small data-resolution-note aria-live="polite"></small></div>
                    <div class="facility-form-full"><label for="resolution-reason-{{ $affectedAppointment->id }}">{{ __('سبب المعالجة') }}</label><textarea id="resolution-reason-{{ $affectedAppointment->id }}" name="reason" rows="2" minlength="3" maxlength="500" required></textarea></div>
                </div>
                <button type="submit" class="facility-primary-button">{{ __('تأكيد المعالجة وحفظ الإشعارات') }}</button>
            </form>
            @else
                <p>{{ __('سُجل الحضور أو بدأت الزيارة؛ راجع الاستقبال لمعالجة الحالة دون تغيير السجل الطبي.') }}</p>
            @endif
        </section>
    @empty
        <div class="facility-membership-empty"><span class="material-symbols-outlined">event_available</span><strong>{{ __('لا توجد حجوزات متأثرة بالجدول الحالي.') }}</strong></div>
    @endforelse
    @if ($scheduleFinancialReviews->isNotEmpty())
    <div class="facility-membership-note"><span class="material-symbols-outlined">account_balance_wallet</span><div>
        <strong>{{ __('مواعيد ملغاة تحتاج مراجعة مالية') }}</strong>
        @foreach ($scheduleFinancialReviews as $reviewAppointment)
            <p>{{ $reviewAppointment->patient_name }} · #{{ $reviewAppointment->id }} — <b dir="ltr">{{ App\Models\DoctorAppointment::formatMoney($reviewAppointment->paidMinor(), $reviewAppointment->currency) }} {{ $reviewAppointment->currency }}</b>
                <a href="{{ route('facility.collections.index', ['doctor_facility_id' => $membership->id, 'search' => $reviewAppointment->id, 'from' => $reviewAppointment->starts_at->setTimezone(config('thera.schedule_timezone'))->toDateString(), 'to' => $reviewAppointment->starts_at->setTimezone(config('thera.schedule_timezone'))->toDateString()]) }}">{{ __('مراجعة التحصيل') }}</a>
            </p>
        @endforeach
    </div></div>
    @endif
</section>
@endif

<form id="facility-schedule-form" method="POST" action="{{ route('facility.doctors.schedule.store', $membership) }}" data-facility-ajax>
    @csrf
    <input type="hidden" name="revision" value="{{ $membership->schedule?->revision ?? 0 }}">
    <input type="hidden" name="periods_payload" id="facility-schedule-periods-payload">

    <div class="facility-schedule-layout">
        <section class="facility-panel facility-schedule-week-panel">
            <header class="facility-membership-panel-head">
                <div>
                    <span class="facility-membership-panel-icon material-symbols-outlined">date_range</span>
                    <div><h2>{{ __('facility_doctors.weekly_working_schedule') }}</h2><p>{{ __('facility_doctors.add_multiple_periods_per_day_and_link') }}</p></div>
                </div>
                <button type="button" class="facility-secondary-button" data-schedule-period-create @disabled(! $canEditSchedule || $membership->services->isEmpty())>
                    <span class="material-symbols-outlined">add</span>{{ __('facility_doctors.add_period') }}
                </button>
            </header>
            <div class="facility-doctors-table-wrap">
                <table class="facility-doctors-table facility-schedule-table">
                    <thead><tr><th>{{ __('facility_doctors.day') }}</th><th>{{ __('facility_doctors.status') }}</th><th>{{ __('facility_doctors.working_hours_start') }}</th><th>{{ __('facility_doctors.working_hours_end') }}</th><th>{{ __('facility_doctors.services_and_breaks') }}</th><th>{{ __('facility_doctors.actions') }}</th></tr></thead>
                    <tbody id="facility-schedule-week-body"></tbody>
                </table>
            </div>
        </section>

        <aside class="facility-panel facility-schedule-capacity-panel">
            <header><div><span class="material-symbols-outlined">groups</span><h2>{{ __('facility_doctors.thera_booking_capacity') }}</h2></div></header>
            <div class="facility-schedule-capacity-body">
                <label for="facility-schedule-capacity">{{ __('facility_doctors.maximum_patients_per_day') }}</label>
                <div class="facility-schedule-capacity-input"><input id="facility-schedule-capacity" name="daily_capacity" type="number" min="0" max="500" step="1" value="{{ $membership->schedule?->daily_capacity ?? 0 }}" required @disabled(! $canEditSchedule)><span>{{ __('facility_doctors.patients') }}</span></div>
                <small>{{ __('facility_doctors.zero_disables_thera_bookings_it_does_not') }}</small>
                <input type="hidden" name="is_active" value="0">
                <label class="facility-schedule-switch" for="facility-schedule-active">
                    <input id="facility-schedule-active" name="is_active" type="checkbox" value="1" @checked($membership->schedule?->is_active) @disabled(! $canActivateServices)>
                    <span></span>
                    {{ __('facility_doctors.enable_schedule_for_booking') }}
                </label>
                <small>{{ __('facility_doctors.disabling_the_schedule_preserves_periods_and_exceptions') }}</small>
            </div>
            <footer><button type="submit" class="facility-primary-button" @disabled(! $canEditSchedule || $membership->services->isEmpty())><span class="material-symbols-outlined">save</span>{{ __('facility_doctors.save_schedule') }}</button></footer>
        </aside>
    </div>
</form>

<section class="facility-panel facility-schedule-exceptions-panel">
    <header class="facility-membership-panel-head">
        <div>
            <span class="facility-membership-panel-icon material-symbols-outlined">event_busy</span>
            <div><h2>{{ __('facility_doctors.schedule_exceptions') }}</h2><p>{{ __('facility_doctors.leave_closure_or_special_hours_replace_the') }}</p></div>
        </div>
        <button type="button" class="facility-primary-button" data-schedule-exception-create @disabled(! $canEditSchedule || ! $membership->schedule || $membership->services->isEmpty())><span class="material-symbols-outlined">add</span>{{ __('facility_doctors.add_exception') }}</button>
    </header>
    <div class="facility-doctors-table-wrap">
        <table class="facility-doctors-table facility-schedule-exceptions-table">
            <thead><tr><th>{{ __('facility_doctors.date') }}</th><th>{{ __('facility_doctors.exception_type') }}</th><th>{{ __('facility_doctors.special_hours') }}</th><th>{{ __('facility_doctors.note') }}</th><th>{{ __('facility_doctors.actions') }}</th></tr></thead>
            <tbody>
            @forelse ($membership->schedule?->exceptions ?? [] as $exception)
                <tr>
                    <td><strong dir="ltr">{{ $exception->date->format('Y/m/d') }}</strong></td>
                    <td><span class="facility-schedule-exception-type">{{ __('facility_doctors.exception_types.'.$exception->type) }}</span></td>
                    <td>@forelse($exception->periods ?? [] as $period)<span class="facility-schedule-special-time" dir="ltr">{{ $period['start'] }} – {{ $period['end'] }}</span>@empty<span>—</span>@endforelse</td>
                    <td><span class="facility-membership-instructions">{{ $exception->note ?: '—' }}</span></td>
                    <td>
                        <div class="facility-doctor-actions">
                            @if ($exception->date->toDateString() >= $today)
                                <button type="button" data-schedule-exception-edit data-action="{{ route('facility.doctors.schedule.exceptions.update', [$membership, $exception]) }}" data-date="{{ $exception->date->toDateString() }}" data-type="{{ $exception->type }}" data-note="{{ $exception->note }}" data-periods='@json($exception->periods ?? [])' aria-label="{{ __('facility_doctors.edit_exception') }}" title="{{ __('facility_doctors.edit_exception') }}"><span class="material-symbols-outlined">edit</span></button>
                            @endif
                            <form method="POST" action="{{ route('facility.doctors.schedule.exceptions.destroy', [$membership, $exception]) }}" data-facility-ajax data-facility-confirm="{{ __('facility_doctors.delete_schedule_exception') }}" data-facility-confirm-text="{{ __('facility_doctors.this_date_will_return_to_the_weekly') }}">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="revision" value="{{ $membership->schedule->revision }}">
                                <button type="submit" class="is-danger" aria-label="{{ __('facility_doctors.delete_exception') }}" title="{{ __('facility_doctors.delete_exception') }}"><span class="material-symbols-outlined">delete</span></button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="facility-membership-empty"><span class="material-symbols-outlined">event_available</span><strong>{{ $membership->schedule ? __('facility_doctors.no_schedule_exceptions') : __('facility_doctors.save_the_schedule_first') }}</strong><p>{{ __('facility_doctors.add_leave_an_emergency_closure_or_special') }}</p></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<div id="facility-schedule-period-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="facility-schedule-period-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="facility-schedule-period-title">{{ __('facility_doctors.add_working_period') }}</h2><p>{{ __('facility_doctors.choose_the_day_hours_services_and_breaks') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('facility_doctors.close') }}"><span class="material-symbols-outlined">close</span></button></header>
        <div class="facility-onboarding-modal-body facility-form-grid">
            <div class="facility-form-full"><label for="facility-schedule-period-day">{{ __('facility_doctors.day') }}</label><select id="facility-schedule-period-day">@foreach(__('facility_doctors.days') as $dayNumber => $dayLabel)<option value="{{ $dayNumber }}">{{ $dayLabel }}</option>@endforeach</select></div>
            <div><label for="facility-schedule-period-start">{{ __('facility_doctors.working_hours_start') }}</label><input id="facility-schedule-period-start" type="time"></div>
            <div><label for="facility-schedule-period-end">{{ __('facility_doctors.working_hours_end') }}</label><input id="facility-schedule-period-end" type="time"></div>
            <div class="facility-form-full"><label for="facility-schedule-period-services">{{ __('facility_doctors.services_available_during_this_period') }}</label><select id="facility-schedule-period-services" multiple data-placeholder="{{ __('facility_doctors.search_and_choose_services') }}">@foreach($membership->services as $service)<option value="{{ $service->id }}">{{ $service->name }} — {{ $service->duration_minutes }} {{ __('facility_doctors.minutes') }}{{ $service->is_active ? '' : __('facility_doctors.inactive') }}</option>@endforeach</select></div>
            <div class="facility-form-full facility-schedule-breaks-block"><div><label>{{ __('facility_doctors.break_periods_156') }}</label><button type="button" class="facility-secondary-button" data-schedule-break-add><span class="material-symbols-outlined">add</span>{{ __('facility_doctors.add_break') }}</button></div><div id="facility-schedule-period-breaks"></div></div>
        </div>
        <footer class="facility-modal-actions"><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility_doctors.cancel') }}</button><button type="button" class="facility-primary-button" data-schedule-period-apply>{{ __('facility_doctors.apply_period') }}</button></footer>
    </section>
</div>

<div id="facility-schedule-exception-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="facility-schedule-exception-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="facility-schedule-exception-title">{{ __('facility_doctors.add_exception') }}</h2><p>{{ __('facility_doctors.an_exception_overrides_working_hours_on_the') }}</p></div><button type="button" data-facility-modal-close aria-label="{{ __('facility_doctors.close') }}"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-schedule-exception-form" method="POST" action="{{ route('facility.doctors.schedule.exceptions.store', $membership) }}" data-store-action="{{ route('facility.doctors.schedule.exceptions.store', $membership) }}" data-facility-ajax>
            @csrf
            <input id="facility-schedule-exception-method" type="hidden" name="_method" value="PUT" disabled>
            <input type="hidden" name="revision" value="{{ $membership->schedule?->revision ?? 0 }}">
            <input id="facility-schedule-exception-periods-payload" type="hidden" name="periods_payload">
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div><label for="facility-schedule-exception-type">{{ __('facility_doctors.exception_type') }}</label><select id="facility-schedule-exception-type" name="type" required>@foreach(__('facility_doctors.exception_types') as $type => $label)<option value="{{ $type }}">{{ $label }}</option>@endforeach</select></div>
                <div><label for="facility-schedule-exception-date">{{ __('facility_doctors.date') }}</label><input id="facility-schedule-exception-date" name="date" type="date" min="{{ $today }}" max="{{ $maxScheduleDate }}" required></div>
                <div id="facility-schedule-special-hours" class="facility-form-full facility-schedule-special-hours" hidden><div><label>{{ __('facility_doctors.special_working_hours') }}</label><button type="button" class="facility-secondary-button" data-schedule-special-add><span class="material-symbols-outlined">add</span>{{ __('facility_doctors.add_period') }}</button></div><div id="facility-schedule-special-periods"></div></div>
                <div class="facility-form-full"><label for="facility-schedule-exception-note">{{ __('facility_doctors.note_160') }}</label><textarea id="facility-schedule-exception-note" name="note" rows="3" maxlength="500" placeholder="{{ __('facility_doctors.reason_for_leave_or_details_of_special') }}"></textarea></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>{{ __('facility_doctors.cancel') }}</button><button type="submit" class="facility-primary-button">{{ __('facility_doctors.save_exception') }}</button></footer>
        </form>
    </section>
</div>

<script type="application/json" id="facility-schedule-state">{!! json_encode([
    'days' => __('facility_doctors.days'),
    'periods' => $membership->schedule?->periods ?? [],
    'services' => $membership->services->map(fn ($service) => ['id' => $service->id, 'name' => $service->name, 'duration' => $service->duration_minutes, 'is_active' => $service->is_active])->values(),
    'canEdit' => $canEditSchedule,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
