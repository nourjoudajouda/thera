@php
    $readinessItems = collect([
        [
            'label' => 'عضوية الطبيب',
            'description' => $membership->membership_status === App\Models\DoctorFacility::STATUS_ACTIVE ? 'العضوية نشطة داخل المركز.' : 'فعّل العضوية لإتاحة التشغيل والحجز.',
            'ready' => $membership->membership_status === App\Models\DoctorFacility::STATUS_ACTIVE,
            'icon' => 'badge',
        ],
        [
            'label' => 'التحقق المهني',
            'description' => $membership->doctor->verification_status === 'verified' ? 'تم توثيق الطبيب في THERA.' : 'التحقق المهني للطبيب غير مكتمل.',
            'ready' => $membership->doctor->verification_status === 'verified',
            'icon' => 'verified',
        ],
        [
            'label' => 'الخدمات المتاحة',
            'description' => $activeServicesCount > 0 ? $activeServicesCount.' خدمة متاحة للحجز.' : 'اربط خدمة واحدة على الأقل وفعّلها.',
            'ready' => $activeServicesCount > 0,
            'icon' => 'medical_services',
            'url' => route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'services']),
        ],
        [
            'label' => 'جدول العمل',
            'description' => $hasOperationalSchedule ? $scheduleSummary['days'].' أيام عمل وسعة '.$membership->schedule->daily_capacity.' مواعيد يوميًا.' : 'أكمل أيام العمل والسعة اليومية وفعّل الجدول.',
            'ready' => $hasOperationalSchedule,
            'icon' => 'calendar_month',
            'url' => route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'schedule']),
        ],
        [
            'label' => 'حجوزات المركز',
            'description' => $membership->facility->is_active && $membership->facility->bookings_enabled ? 'المركز نشط ويقبل الحجوزات.' : 'فعّل المركز وإتاحة الحجوزات أولًا.',
            'ready' => $membership->facility->is_active && $membership->facility->bookings_enabled,
            'icon' => 'event_available',
        ],
    ]);
    $readyItemsCount = $readinessItems->where('ready', true)->count();
@endphp

<section class="facility-membership-summary-grid" aria-label="ملخص تفاصيل العضوية">
    <article class="facility-panel facility-membership-overview-panel">
        <header class="facility-membership-summary-head">
            <div>
                <span class="facility-membership-panel-icon material-symbols-outlined">assignment_ind</span>
                <div>
                    <h2>بيانات الارتباط بالمركز</h2>
                    <p>البيانات التشغيلية الخاصة بعضوية الطبيب في {{ $membership->facility->name }}.</p>
                </div>
            </div>
            @if ($isConfigurable)
                <button type="button" class="facility-secondary-button" data-facility-modal-open="doctor-membership-edit-modal">
                    <span class="material-symbols-outlined">edit</span>
                    تعديل العضوية
                </button>
            @endif
        </header>

        <dl class="facility-membership-details-list">
            <div><dt>رقم العضوية</dt><dd><bdi dir="ltr">M-{{ str_pad((string) $membership->id, 6, '0', STR_PAD_LEFT) }}</bdi></dd></div>
            <div><dt>الدور داخل المركز</dt><dd>{{ $membership->role }}</dd></div>
            <div><dt>التخصص المعتمد</dt><dd>{{ $specialty?->name_ar ?: 'غير محدد' }}</dd></div>
            <div><dt>حالة العضوية</dt><dd><span class="facility-doctor-status is-{{ $membership->membership_status }}">{{ $membershipStatusLabel }}</span></dd></div>
            <div><dt>تاريخ بدء الارتباط</dt><dd><bdi dir="ltr">{{ $membership->created_at?->format('Y/m/d') ?: '—' }}</bdi></dd></div>
            <div><dt>الظهور العام</dt><dd>{{ $membership->is_public ? 'ظاهر للمرضى' : 'غير ظاهر للمرضى' }}</dd></div>
        </dl>

        <div class="facility-membership-contact-card">
            <div><span class="material-symbols-outlined">mail</span><p><small>البريد الإلكتروني</small><strong><bdi dir="ltr">{{ $membership->doctor->email }}</bdi></strong></p></div>
            <div><span class="material-symbols-outlined">call</span><p><small>رقم الهاتف</small><strong>@if ($membership->doctor->phone)<bdi dir="ltr">{{ $membership->doctor->phone }}</bdi>@else غير مسجل @endif</strong></p></div>
        </div>
    </article>

    <aside class="facility-panel facility-membership-readiness-panel">
        <header>
            <div>
                <span class="facility-membership-panel-icon material-symbols-outlined">fact_check</span>
                <div><h2>جاهزية الحجز</h2><p>المتطلبات التشغيلية لبدء استقبال المواعيد.</p></div>
            </div>
            <span class="facility-membership-readiness-score {{ $isBookingReady ? 'is-ready' : '' }}">{{ $readyItemsCount }}/{{ $readinessItems->count() }}</span>
        </header>

        <div class="facility-membership-readiness-track" aria-hidden="true"><span style="width: {{ ($readyItemsCount / $readinessItems->count()) * 100 }}%"></span></div>

        <ul class="facility-membership-readiness-list">
            @foreach ($readinessItems as $item)
                <li class="{{ $item['ready'] ? 'is-ready' : '' }}">
                    <span class="material-symbols-outlined">{{ $item['ready'] ? 'check_circle' : $item['icon'] }}</span>
                    <div><strong>{{ $item['label'] }}</strong><small>{{ $item['description'] }}</small></div>
                    @isset($item['url'])
                        <a href="{{ $item['url'] }}" data-facility-ajax-link aria-label="إدارة {{ $item['label'] }}"><span class="material-symbols-outlined">arrow_back</span></a>
                    @endisset
                </li>
            @endforeach
        </ul>

        <p class="facility-membership-booking-state {{ $isBookingReady ? 'is-ready' : '' }}">
            <span class="material-symbols-outlined">{{ $isBookingReady ? 'event_available' : 'info' }}</span>
            {{ $isBookingReady ? 'الطبيب جاهز لاستقبال الحجوزات عبر THERA.' : 'أكمل العناصر غير الجاهزة قبل فتح الحجوزات للطبيب.' }}
        </p>
    </aside>
</section>

<section class="facility-membership-summary-lower-grid">
    <article class="facility-panel facility-membership-staff-preview">
        <header class="facility-membership-summary-head">
            <div>
                <span class="facility-membership-panel-icon material-symbols-outlined">group</span>
                <div><h2>الوصول التشغيلي</h2><p>الموظفون المخوّلون للعمل على مواعيد هذا الطبيب.</p></div>
            </div>
            <a href="{{ route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'staff']) }}" class="facility-secondary-button" data-facility-ajax-link>إدارة الصلاحيات</a>
        </header>
        <div class="facility-membership-inline-stats">
            <div><strong>{{ $staffSummary['active'] }}</strong><span>موظفون مخوّلون</span></div>
            <div><strong>{{ $staffSummary['permissions'] }}</strong><span>صلاحيات تشغيلية مستخدمة</span></div>
        </div>
        <p class="facility-membership-scope-note"><span class="material-symbols-outlined">shield_lock</span>هذه الصلاحيات لا تمنح وصولًا سريريًا إلى الوصفات أو الملاحظات الطبية أو مستندات المريض.</p>
    </article>

    <article class="facility-panel facility-membership-actions-panel">
        <header class="facility-membership-summary-head">
            <div>
                <span class="facility-membership-panel-icon material-symbols-outlined">settings</span>
                <div><h2>إدارة العضوية</h2><p>تحكم في الدور والحالة التشغيلية للارتباط.</p></div>
            </div>
        </header>

        @if ($isConfigurable)
            <button type="button" class="facility-membership-action-row" data-facility-modal-open="doctor-membership-edit-modal">
                <span class="material-symbols-outlined">manage_accounts</span>
                <span><strong>تعديل الدور أو حالة العضوية</strong><small>يمكن إيقاف العضوية مؤقتًا وإعادة تفعيلها لاحقًا.</small></span>
                <span class="material-symbols-outlined">arrow_back</span>
            </button>
        @else
            <div class="facility-membership-action-row is-disabled">
                <span class="material-symbols-outlined">hourglass_top</span>
                <span><strong>الإعدادات غير متاحة الآن</strong><small>تُتاح بعد قبول طلب الارتباط وتفعيل العضوية.</small></span>
            </div>
        @endif

        <div class="facility-membership-action-row is-disabled is-danger">
            <span class="material-symbols-outlined">link_off</span>
            <span><strong>إنهاء الارتباط</strong><small>يتطلب أولًا معالجة المواعيد المستقبلية والتسويات والصلاحيات المرتبطة.</small></span>
            <span class="facility-membership-coming-soon">محمي</span>
        </div>
    </article>
</section>

@if ($isConfigurable)
    <div id="doctor-membership-edit-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-membership-edit-title" hidden>
        <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
        <section class="facility-onboarding-modal-card">
            <header>
                <div><h2 id="doctor-membership-edit-title">تعديل عضوية الطبيب</h2><p>التعديل يخص ارتباط الطبيب بهذا المركز فقط.</p></div>
                <button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button>
            </header>
            <form method="POST" action="{{ route('facility.doctors.update', $membership) }}" data-facility-ajax>
                @csrf
                @method('PATCH')
                <input type="hidden" name="context" value="summary">
                <div class="facility-onboarding-modal-body facility-form-grid">
                    <div class="facility-form-full">
                        <label for="doctor-membership-role">الدور داخل المركز *</label>
                        <select id="doctor-membership-role" name="role" required data-placeholder="ابحث عن الدور">
                            <option value="طبيب معالج" @selected($membership->role === 'طبيب معالج')>طبيب معالج</option>
                            <option value="طبيب زائر" @selected($membership->role === 'طبيب زائر')>طبيب زائر</option>
                        </select>
                    </div>
                    <div class="facility-form-full">
                        <label for="doctor-membership-status">حالة العضوية *</label>
                        <select id="doctor-membership-status" name="membership_status" required data-placeholder="ابحث عن الحالة">
                            <option value="{{ App\Models\DoctorFacility::STATUS_ACTIVE }}" @selected($membership->membership_status === App\Models\DoctorFacility::STATUS_ACTIVE)>نشطة</option>
                            <option value="{{ App\Models\DoctorFacility::STATUS_SUSPENDED }}" @selected($membership->membership_status === App\Models\DoctorFacility::STATUS_SUSPENDED)>متوقفة مؤقتًا</option>
                        </select>
                    </div>
                    <div class="facility-form-full facility-membership-modal-note">
                        <span class="material-symbols-outlined">info</span>
                        <p>إيقاف العضوية يوقف ظهور الطبيب والحجز الجديد داخل هذا المركز، من دون حذف سجله أو ملفه المهني.</p>
                    </div>
                </div>
                <footer>
                    <button type="button" class="facility-secondary-button" data-facility-modal-close>إلغاء</button>
                    <button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">save</span>حفظ التغييرات</button>
                </footer>
            </form>
        </section>
    </div>
@endif
