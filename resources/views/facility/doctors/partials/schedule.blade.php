@unless ($canActivateServices)
    <div class="facility-membership-note" role="note">
        <span class="material-symbols-outlined">info</span>
        <p>يمكن تجهيز الدوام وحفظه متوقفًا، لكن تفعيله للحجز يتطلب عضوية نشطة وطبيبًا موثقًا وتفعيل حجوزات المركز.</p>
    </div>
@endunless

@if ($membership->services->isEmpty())
    <div class="facility-alert facility-alert-error" role="alert">
        <span class="material-symbols-outlined">medical_services</span>
        <div>
            <strong>اربط خدمة واحدة على الأقل قبل إعداد الجدول</strong>
            <p>كل فترة دوام يجب أن ترتبط بخدمة من خدمات الطبيب داخل هذا المركز.</p>
            <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'services']) }}">الانتقال إلى الخدمات والأسعار</a>
        </div>
    </div>
@endif

<section class="facility-schedule-summary" aria-label="ملخص جدول الطبيب">
    <article><span class="material-symbols-outlined">calendar_month</span><div><strong id="facility-schedule-days">{{ $scheduleSummary['days'] }}</strong><b>أيام العمل</b></div></article>
    <article><span class="material-symbols-outlined">schedule</span><div><strong id="facility-schedule-hours">{{ $scheduleSummary['hours'] }}</strong><b>ساعات أسبوعية</b></div></article>
    <article><span class="material-symbols-outlined">coffee</span><div><strong id="facility-schedule-breaks-count">{{ $scheduleSummary['breaks'] }}</strong><b>فترات استراحة</b></div></article>
    <article><span class="material-symbols-outlined">event_busy</span><div><strong>{{ $scheduleSummary['exceptions'] }}</strong><b>استثناءات قادمة</b></div></article>
</section>

<form id="facility-schedule-form" method="POST" action="{{ route('facility.doctors.schedule.store', $membership) }}" data-facility-ajax>
    @csrf
    <input type="hidden" name="revision" value="{{ $membership->schedule?->revision ?? 0 }}">
    <input type="hidden" name="periods_payload" id="facility-schedule-periods-payload">

    <div class="facility-schedule-layout">
        <section class="facility-panel facility-schedule-week-panel">
            <header class="facility-membership-panel-head">
                <div>
                    <span class="facility-membership-panel-icon material-symbols-outlined">date_range</span>
                    <div><h2>جدول العمل الأسبوعي</h2><p>يمكن إضافة أكثر من فترة في اليوم وربط كل فترة بخدمات محددة.</p></div>
                </div>
                <button type="button" class="facility-secondary-button" data-schedule-period-create @disabled(! $canEditSchedule || $membership->services->isEmpty())>
                    <span class="material-symbols-outlined">add</span>إضافة فترة
                </button>
            </header>
            <div class="facility-doctors-table-wrap">
                <table class="facility-doctors-table facility-schedule-table">
                    <thead><tr><th>اليوم</th><th>الحالة</th><th>بداية الدوام</th><th>نهاية الدوام</th><th>الخدمات والاستراحات</th><th>الإجراءات</th></tr></thead>
                    <tbody id="facility-schedule-week-body"></tbody>
                </table>
            </div>
        </section>

        <aside class="facility-panel facility-schedule-capacity-panel">
            <header><div><span class="material-symbols-outlined">groups</span><h2>سعة حجوزات THERA</h2></div></header>
            <div class="facility-schedule-capacity-body">
                <label for="facility-schedule-capacity">عدد المرضى المسموح يوميًا</label>
                <div class="facility-schedule-capacity-input"><input id="facility-schedule-capacity" name="daily_capacity" type="number" min="0" max="500" step="1" value="{{ $membership->schedule?->daily_capacity ?? 0 }}" required @disabled(! $canEditSchedule)><span>مريض</span></div>
                <small>صفر يعني عدم إتاحة حجوزات THERA، ولا يعني سعة غير محدودة.</small>
                <input type="hidden" name="is_active" value="0">
                <label class="facility-schedule-switch" for="facility-schedule-active">
                    <input id="facility-schedule-active" name="is_active" type="checkbox" value="1" @checked($membership->schedule?->is_active) @disabled(! $canActivateServices)>
                    <span></span>
                    تفعيل الجدول للحجز
                </label>
                <small>إيقاف الجدول يحتفظ بالفترات والاستثناءات دون عرض أوقات جديدة للحجز.</small>
            </div>
            <footer><button type="submit" class="facility-primary-button" @disabled(! $canEditSchedule || $membership->services->isEmpty())><span class="material-symbols-outlined">save</span>حفظ الجدول</button></footer>
        </aside>
    </div>
</form>

<section class="facility-panel facility-schedule-exceptions-panel">
    <header class="facility-membership-panel-head">
        <div>
            <span class="facility-membership-panel-icon material-symbols-outlined">event_busy</span>
            <div><h2>استثناءات الجدول</h2><p>إجازة أو إغلاق أو ساعات خاصة تستبدل دوام التاريخ المحدد فقط.</p></div>
        </div>
        <button type="button" class="facility-primary-button" data-schedule-exception-create @disabled(! $canEditSchedule || ! $membership->schedule || $membership->services->isEmpty())><span class="material-symbols-outlined">add</span>إضافة استثناء</button>
    </header>
    <div class="facility-doctors-table-wrap">
        <table class="facility-doctors-table facility-schedule-exceptions-table">
            <thead><tr><th>التاريخ</th><th>نوع الاستثناء</th><th>الساعات الخاصة</th><th>الملاحظة</th><th>الإجراءات</th></tr></thead>
            <tbody>
            @forelse ($membership->schedule?->exceptions ?? [] as $exception)
                <tr>
                    <td><strong dir="ltr">{{ $exception->date->format('Y/m/d') }}</strong></td>
                    <td><span class="facility-schedule-exception-type">{{ App\Models\DoctorScheduleException::TYPES[$exception->type] }}</span></td>
                    <td>@forelse($exception->periods ?? [] as $period)<span class="facility-schedule-special-time" dir="ltr">{{ $period['start'] }} – {{ $period['end'] }}</span>@empty<span>—</span>@endforelse</td>
                    <td><span class="facility-membership-instructions">{{ $exception->note ?: '—' }}</span></td>
                    <td>
                        <div class="facility-doctor-actions">
                            @if ($exception->date->toDateString() >= $today)
                                <button type="button" data-schedule-exception-edit data-action="{{ route('facility.doctors.schedule.exceptions.update', [$membership, $exception]) }}" data-date="{{ $exception->date->toDateString() }}" data-type="{{ $exception->type }}" data-note="{{ $exception->note }}" data-periods='@json($exception->periods ?? [])' aria-label="تعديل الاستثناء" title="تعديل الاستثناء"><span class="material-symbols-outlined">edit</span></button>
                            @endif
                            <form method="POST" action="{{ route('facility.doctors.schedule.exceptions.destroy', [$membership, $exception]) }}" data-facility-ajax data-facility-confirm="حذف استثناء الجدول؟" data-facility-confirm-text="سيعود هذا التاريخ إلى الجدول الأسبوعي بعد الحذف.">
                                @csrf
                                @method('DELETE')
                                <input type="hidden" name="revision" value="{{ $membership->schedule->revision }}">
                                <button type="submit" class="is-danger" aria-label="حذف الاستثناء" title="حذف الاستثناء"><span class="material-symbols-outlined">delete</span></button>
                            </form>
                        </div>
                    </td>
                </tr>
            @empty
                <tr><td colspan="5"><div class="facility-membership-empty"><span class="material-symbols-outlined">event_available</span><strong>{{ $membership->schedule ? 'لا توجد استثناءات على الجدول' : 'احفظ الجدول أولًا' }}</strong><p>أضف إجازة، إغلاقًا طارئًا، أو ساعات عمل خاصة.</p></div></td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
</section>

<div id="facility-schedule-period-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="facility-schedule-period-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="facility-schedule-period-title">إضافة فترة دوام</h2><p>حدد اليوم والساعات والخدمات والاستراحات.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <div class="facility-onboarding-modal-body facility-form-grid">
            <div class="facility-form-full"><label for="facility-schedule-period-day">اليوم</label><select id="facility-schedule-period-day">@foreach(App\Models\DoctorSchedule::DAYS as $dayNumber => $dayLabel)<option value="{{ $dayNumber }}">{{ $dayLabel }}</option>@endforeach</select></div>
            <div><label for="facility-schedule-period-start">بداية الدوام</label><input id="facility-schedule-period-start" type="time"></div>
            <div><label for="facility-schedule-period-end">نهاية الدوام</label><input id="facility-schedule-period-end" type="time"></div>
            <div class="facility-form-full"><label for="facility-schedule-period-services">الخدمات المتاحة في الفترة</label><select id="facility-schedule-period-services" multiple data-placeholder="ابحث واختر الخدمات">@foreach($membership->services as $service)<option value="{{ $service->id }}">{{ $service->name }} — {{ $service->duration_minutes }} دقيقة{{ $service->is_active ? '' : ' (متوقفة)' }}</option>@endforeach</select></div>
            <div class="facility-form-full facility-schedule-breaks-block"><div><label>فترات الاستراحة</label><button type="button" class="facility-secondary-button" data-schedule-break-add><span class="material-symbols-outlined">add</span>إضافة استراحة</button></div><div id="facility-schedule-period-breaks"></div></div>
        </div>
        <footer class="facility-modal-actions"><button type="button" class="facility-secondary-button" data-facility-modal-close>إلغاء</button><button type="button" class="facility-primary-button" data-schedule-period-apply>اعتماد الفترة</button></footer>
    </section>
</div>

<div id="facility-schedule-exception-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="facility-schedule-exception-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="facility-schedule-exception-title">إضافة استثناء</h2><p>يأخذ الاستثناء الأولوية على دوام التاريخ المحدد.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <form id="facility-schedule-exception-form" method="POST" action="{{ route('facility.doctors.schedule.exceptions.store', $membership) }}" data-store-action="{{ route('facility.doctors.schedule.exceptions.store', $membership) }}" data-facility-ajax>
            @csrf
            <input id="facility-schedule-exception-method" type="hidden" name="_method" value="PUT" disabled>
            <input type="hidden" name="revision" value="{{ $membership->schedule?->revision ?? 0 }}">
            <input id="facility-schedule-exception-periods-payload" type="hidden" name="periods_payload">
            <div class="facility-onboarding-modal-body facility-form-grid">
                <div><label for="facility-schedule-exception-type">نوع الاستثناء</label><select id="facility-schedule-exception-type" name="type" required>@foreach(App\Models\DoctorScheduleException::TYPES as $type => $label)<option value="{{ $type }}">{{ $label }}</option>@endforeach</select></div>
                <div><label for="facility-schedule-exception-date">التاريخ</label><input id="facility-schedule-exception-date" name="date" type="date" min="{{ $today }}" max="{{ $maxScheduleDate }}" required></div>
                <div id="facility-schedule-special-hours" class="facility-form-full facility-schedule-special-hours" hidden><div><label>ساعات العمل الخاصة</label><button type="button" class="facility-secondary-button" data-schedule-special-add><span class="material-symbols-outlined">add</span>إضافة فترة</button></div><div id="facility-schedule-special-periods"></div></div>
                <div class="facility-form-full"><label for="facility-schedule-exception-note">ملاحظة</label><textarea id="facility-schedule-exception-note" name="note" rows="3" maxlength="500" placeholder="سبب الإجازة أو تفاصيل الساعات الخاصة"></textarea></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>إلغاء</button><button type="submit" class="facility-primary-button">حفظ الاستثناء</button></footer>
        </form>
    </section>
</div>

<script type="application/json" id="facility-schedule-state">{!! json_encode([
    'days' => App\Models\DoctorSchedule::DAYS,
    'periods' => $membership->schedule?->periods ?? [],
    'services' => $membership->services->map(fn ($service) => ['id' => $service->id, 'name' => $service->name, 'duration' => $service->duration_minutes, 'is_active' => $service->is_active])->values(),
    'canEdit' => $canEditSchedule,
], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}</script>
