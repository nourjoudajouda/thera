<div class="facility-membership-note facility-staff-scope-note" role="note">
    <span class="material-symbols-outlined">shield_lock</span>
    <p><strong>صلاحيات تشغيلية محدودة:</strong> التخويل هنا يخص مواعيد هذا الطبيب داخل المركز فقط، ولا يمنح الموظف وصولًا إلى الملف الطبي أو الملاحظات السريرية أو الوصفات.</p>
</div>

<section class="facility-schedule-summary facility-staff-summary" aria-label="ملخص الموظفين المخولين">
    <article><span class="material-symbols-outlined">groups</span><div><strong>{{ $staffSummary['total'] }}</strong><b>إجمالي الموظفين</b></div></article>
    <article><span class="material-symbols-outlined">verified_user</span><div><strong>{{ $staffSummary['active'] }}</strong><b>تخويل نشط</b></div></article>
    <article><span class="material-symbols-outlined">key</span><div><strong>{{ $staffSummary['permissions'] }}</strong><b>أنواع صلاحيات مستخدمة</b></div></article>
    <article><span class="material-symbols-outlined">history</span><div><strong>{{ $staffSummary['updated_at']?->diffForHumans() ?: '—' }}</strong><b>آخر تعديل</b></div></article>
</section>

@unless ($canManageStaff)
    <div class="facility-alert facility-alert-error" role="alert">
        <span class="material-symbols-outlined">lock</span>
        <div><strong>إدارة التخويل غير متاحة</strong><p>يلزم دور إداري نشط وعضوية طبيب مقبولة لإضافة الموظفين أو تعديل صلاحياتهم.</p></div>
    </div>
@endunless

<section class="facility-panel facility-staff-panel">
    <header class="facility-membership-panel-head">
        <div>
            <span class="facility-membership-panel-icon material-symbols-outlined">admin_panel_settings</span>
            <div><h2>الموظفون المخوّلون بإدارة المواعيد</h2><p>حدّد ما يمكن لكل موظف تنفيذه على مواعيد هذا الطبيب داخل المركز.</p></div>
        </div>
        <button type="button" class="facility-primary-button" data-doctor-staff-create data-facility-modal-open="doctor-staff-modal" @disabled(! $canManageStaff || $availableStaff->isEmpty())>
            <span class="material-symbols-outlined">person_add</span>
            إضافة موظف
        </button>
    </header>

    @if ($membership->staffAuthorizations->isEmpty())
        <div class="facility-membership-empty">
            <span class="material-symbols-outlined">manage_accounts</span>
            <strong>لا يوجد موظفون مخوّلون لهذا الطبيب</strong>
            <p>{{ $availableStaff->isEmpty() ? 'أضف موظفين إلى حساب المركز أولًا، ثم ارجع لتحديد صلاحياتهم.' : 'أضف موظفًا وحدد صلاحيات المواعيد التي يحتاجها فقط.' }}</p>
        </div>
    @else
        <div class="facility-doctors-table-wrap">
            <table class="facility-doctors-table facility-staff-table">
                <thead><tr><th>الموظف</th><th>دوره في المركز</th><th>صلاحيات المواعيد</th><th>الحالة</th><th>آخر تعديل</th><th>الإجراءات</th></tr></thead>
                <tbody>
                @foreach ($membership->staffAuthorizations as $authorization)
                    <tr>
                        <td>
                            <div class="facility-staff-identity"><span>{{ mb_substr($authorization->facilityUser->name, 0, 1) }}</span><div><strong>{{ $authorization->facilityUser->name }}</strong><small dir="ltr">{{ $authorization->facilityUser->email }}</small></div></div>
                        </td>
                        <td><strong>{{ App\Models\FacilityUser::ROLES[$authorization->facilityUser->role] ?? $authorization->facilityUser->role }}</strong></td>
                        <td><div class="facility-staff-permissions">@foreach ($authorization->permissions as $permission)<span>{{ App\Models\DoctorFacilityStaffAuthorization::PERMISSIONS[$permission] ?? $permission }}</span>@endforeach</div></td>
                        <td><span class="facility-doctor-status {{ $authorization->is_active ? 'is-active' : 'is-suspended' }}">{{ $authorization->is_active ? 'نشط' : 'ملغى' }}</span></td>
                        <td>
                            <strong>{{ $authorization->updated_at->diffForHumans() }}</strong>
                            <small>{{ $authorization->latestEvent?->actor?->name ? 'بواسطة '.$authorization->latestEvent->actor->name : 'سجل محفوظ' }}</small>
                        </td>
                        <td>
                            <div class="facility-doctor-actions">
                                <button type="button" data-doctor-staff-edit data-facility-modal-open="doctor-staff-modal" data-action="{{ route('facility.doctors.staff-authorizations.update', [$membership, $authorization]) }}" data-name="{{ $authorization->facilityUser->name }}" data-permissions='@json($authorization->permissions)' data-active="{{ $authorization->is_active ? '1' : '0' }}" aria-label="تعديل صلاحيات {{ $authorization->facilityUser->name }}" title="تعديل الصلاحيات" @disabled(! $canManageStaff)><span class="material-symbols-outlined">edit</span></button>
                                @if ($authorization->is_active)
                                    <form method="POST" action="{{ route('facility.doctors.staff-authorizations.destroy', [$membership, $authorization]) }}" data-facility-ajax data-facility-confirm="إلغاء تخويل الموظف؟" data-facility-confirm-text="سيفقد {{ $authorization->facilityUser->name }} صلاحيات مواعيد هذا الطبيب، مع الاحتفاظ بسجل العملية." data-facility-confirm-button="نعم، إلغاء التخويل">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="is-danger" aria-label="إلغاء تخويل {{ $authorization->facilityUser->name }}" title="إلغاء التخويل" @disabled(! $canManageStaff)><span class="material-symbols-outlined">person_remove</span></button>
                                    </form>
                                @endif
                            </div>
                        </td>
                    </tr>
                @endforeach
                </tbody>
            </table>
        </div>
    @endif

    <footer class="facility-membership-panel-footer">
        <span class="material-symbols-outlined">fact_check</span>
        <p>يُحفظ سجل المنح والتعديل والإلغاء تلقائيًا باسم الموظف الإداري الذي نفّذ العملية.</p>
    </footer>
</section>

<div id="doctor-staff-modal" class="facility-onboarding-modal" role="dialog" aria-modal="true" aria-labelledby="doctor-staff-modal-title" hidden>
    <div class="facility-onboarding-modal-backdrop" data-facility-modal-close></div>
    <section class="facility-onboarding-modal-card facility-onboarding-modal-card-wide">
        <header><div><h2 id="doctor-staff-modal-title">تخويل موظف</h2><p id="doctor-staff-modal-subtitle">اختر موظفًا وحدد أقل صلاحيات يحتاجها لإدارة مواعيد الطبيب.</p></div><button type="button" data-facility-modal-close aria-label="إغلاق"><span class="material-symbols-outlined">close</span></button></header>
        <form id="doctor-staff-form" method="POST" action="{{ route('facility.doctors.staff-authorizations.store', $membership) }}" data-store-action="{{ route('facility.doctors.staff-authorizations.store', $membership) }}" data-facility-ajax>
            @csrf
            <input id="doctor-staff-method" type="hidden" name="_method" value="PUT" disabled>
            <div class="facility-onboarding-modal-body">
                <div id="doctor-staff-select-block" class="facility-staff-field">
                    <label for="doctor-staff-user">موظف المركز *</label>
                    <select id="doctor-staff-user" name="facility_user_id" required data-placeholder="ابحث باسم الموظف أو بريده">
                        <option value="">اختر موظفًا</option>
                        @foreach ($availableStaff as $staffMember)
                            <option value="{{ $staffMember->id }}">{{ $staffMember->name }} — {{ App\Models\FacilityUser::ROLES[$staffMember->role] ?? $staffMember->role }} — {{ $staffMember->email }}</option>
                        @endforeach
                    </select>
                </div>
                <div id="doctor-staff-editing" class="facility-staff-editing" hidden><span class="material-symbols-outlined">person</span><div><small>تعديل صلاحيات</small><strong id="doctor-staff-editing-name"></strong></div></div>

                <fieldset class="facility-staff-permission-fieldset">
                    <legend>صلاحيات المواعيد *</legend>
                    <p>اختر الصلاحيات المطلوبة فقط. جميعها محصورة بهذا الطبيب وبهذا المركز.</p>
                    <div class="facility-staff-permission-grid">
                        @foreach (App\Models\DoctorFacilityStaffAuthorization::PERMISSIONS as $permission => $label)
                            <label><input type="checkbox" name="permissions[]" value="{{ $permission }}"><span class="material-symbols-outlined">{{ match ($permission) { 'view_appointments' => 'visibility', 'create_appointments' => 'event_available', 'update_appointments' => 'edit_calendar', 'cancel_appointments' => 'event_busy', default => 'how_to_reg' } }}</span><b>{{ $label }}</b></label>
                        @endforeach
                    </div>
                </fieldset>

                <input type="hidden" name="is_active" value="0">
                <label class="facility-schedule-switch facility-staff-active-switch">
                    <input id="doctor-staff-active" type="checkbox" name="is_active" value="1" checked>
                    <span class="facility-staff-switch-track" aria-hidden="true"></span>
                    <div><strong>تفعيل التخويل</strong><small>يمكن للموظف استخدام الصلاحيات المحددة على مواعيد هذا الطبيب.</small></div>
                </label>

                <div class="facility-staff-security-note"><span class="material-symbols-outlined">health_and_safety</span><p><strong>لا وصول سريري</strong> هذا التخويل لا يشمل التشخيص، الوصفات، الملاحظات الطبية أو مستندات المريض.</p></div>
            </div>
            <footer><button type="button" class="facility-secondary-button" data-facility-modal-close>إلغاء</button><button type="submit" class="facility-primary-button"><span class="material-symbols-outlined">save</span>حفظ الصلاحيات</button></footer>
        </form>
    </section>
</div>
