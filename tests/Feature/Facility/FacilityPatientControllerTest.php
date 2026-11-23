<?php

namespace Tests\Feature\Facility;

use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorPatient;
use App\Models\DoctorPayment;
use App\Models\Facility;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityPatientControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_patients_page_requires_facility_authentication(): void
    {
        $this->get(route('facility.patients.index'))
            ->assertRedirect(route('facility.login'));
    }

    public function test_owner_sees_a_unique_operational_patient_directory_for_their_facility_only(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 08:00', config('thera.schedule_timezone')));
        $facility = Facility::factory()->create();
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id, 'role' => 'owner']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facility->id]);
        $first = $this->appointment($membership, 'ليان الخطيب', '+962790001111', '2026-11-14 09:00');
        $second = $this->appointment($membership, 'ليان الخطيب', '+962790001111', '2026-11-15 09:00', [
            'doctor_patient_id' => $first->doctor_patient_id,
        ]);
        $foreignAppointment = $this->appointment(DoctorFacility::factory()->create(), 'مريض مركز آخر', '+962790009999', '2026-11-14 10:00');
        $testAppointment = $this->appointment($membership, 'مريض تجريبي', '+962790008888', '2026-11-14 11:00', ['is_test' => true]);
        $this->assertSame($first->doctor_patient_id, $second->doctor_patient_id);
        $this->assertTrue($testAppointment->is_test);

        $response = $this->actingAs($owner, 'facility')
            ->get(route('facility.patients.index'));

        $response
            ->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('مرضى المركز')
            ->assertSee('ليان الخطيب')
            ->assertDontSee($foreignAppointment->patient_name)
            ->assertDontSee($testAppointment->patient_name)
            ->assertDontSee('تسويات الأطباء');

        $this->assertSame([$first->doctor_patient_id], collect($response->viewData('patients')->items())->pluck('patient_key')->all());
        $this->assertSame(1, count($response->viewData('patients')->items()));
        $this->assertSame(1, $response->viewData('patients')->total());
        $this->assertSame(1, $response->viewData('summary')['total']);
        $this->assertSame(1, $response->viewData('summary')['upcoming']);
        $patient = $response->viewData('patients')->items()[0];
        $this->assertSame(2, $patient['appointments_count']);
        $this->assertSame($second->id, $patient['record_id']);
        $this->assertNotSame($first->id, $foreignAppointment->id);
    }

    public function test_english_locale_renders_the_patient_directory_and_operational_profile_in_ltr(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 08:00', config('thera.schedule_timezone')));
        $facility = Facility::factory()->create();
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id, 'role' => 'owner']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facility->id]);
        $appointment = $this->appointment($membership, 'Alex Morgan', '+962790001109', '2026-11-14 09:00');

        $this->actingAs($owner, 'facility')
            ->withSession(['facility_locale' => 'en'])
            ->get(route('facility.patients.index', ['patient' => $appointment->id]))
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('Center patients')
            ->assertSee('Patient directory')
            ->assertSee('Has an upcoming appointment')
            ->assertSee('View operational profile')
            ->assertSee('Patient operational profile')
            ->assertSee('Confirmed')
            ->assertDontSee('مرضى المركز')
            ->assertDontSee('الملف التشغيلي للمريض');
    }

    public function test_receptionist_sees_only_patients_of_authorized_doctors(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 08:00', config('thera.schedule_timezone')));
        $facility = Facility::factory()->create();
        $receptionist = FacilityUser::factory()->create([
            'facility_id' => $facility->id,
            'role' => 'receptionist',
        ]);
        $visibleMembership = DoctorFacility::factory()->create(['facility_id' => $facility->id]);
        $hiddenMembership = DoctorFacility::factory()->create(['facility_id' => $facility->id]);
        DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $visibleMembership->id,
            'facility_user_id' => $receptionist->id,
            'permissions' => ['view_appointments'],
            'is_active' => true,
        ]);
        $visible = $this->appointment($visibleMembership, 'مريض الطبيب المخول', '+962790001122', '2026-11-14 09:00');
        $hidden = $this->appointment($hiddenMembership, 'مريض طبيب آخر', '+962790001133', '2026-11-14 10:00');

        $this->actingAs($receptionist, 'facility')
            ->get(route('facility.patients.index'))
            ->assertOk()
            ->assertSee($visible->patient_name)
            ->assertDontSee($hidden->patient_name)
            ->assertViewHas('patients', fn ($patients): bool => $patients->total() === 1);

        $this->actingAs($receptionist, 'facility')
            ->get(route('facility.patients.index', ['doctor_facility_id' => $hiddenMembership->id]))
            ->assertNotFound();
    }

    public function test_family_members_sharing_a_phone_remain_separate_patient_identities(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 08:00', config('thera.schedule_timezone')));
        $facility = Facility::factory()->create();
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id]);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facility->id]);
        $this->appointment($membership, 'الأم هناء', '+962790001199', '2026-11-14 09:00');
        $this->appointment($membership, 'الابنة ريم', '+962790001199', '2026-11-14 10:00');

        $this->actingAs($owner, 'facility')
            ->get(route('facility.patients.index'))
            ->assertOk()
            ->assertSee('الأم هناء')
            ->assertSee('الابنة ريم')
            ->assertViewHas('patients', fn ($patients): bool => $patients->total() === 2);
    }

    public function test_filters_search_patient_state_doctor_and_ledger_balance(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 08:00', config('thera.schedule_timezone')));
        $facility = Facility::factory()->create();
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id]);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facility->id]);
        $due = $this->appointment($membership, 'ريم الحسن', '+962790001144', '2026-11-14 09:00', ['price_minor' => 20000]);
        $settled = $this->appointment($membership, 'سلمى ناصر', '+962790001155', '2026-11-14 10:00', ['price_minor' => 10000]);
        DoctorPayment::factory()->create([
            'doctor_appointment_id' => $settled->id,
            'amount_minor' => 10000,
        ]);

        $this->actingAs($owner, 'facility')
            ->get(route('facility.patients.index', [
                'search' => 'ريم',
                'doctor_facility_id' => $membership->id,
                'state' => 'balance_due',
            ]))
            ->assertOk()
            ->assertSee($due->patient_name)
            ->assertDontSee($settled->patient_name)
            ->assertViewHas('patients', fn ($patients): bool => $patients->total() === 1);
    }

    public function test_patient_detail_shows_only_operational_center_appointments_and_hides_other_tenants(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 08:00', config('thera.schedule_timezone')));
        $facility = Facility::factory()->create();
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id]);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facility->id]);
        $appointment = $this->appointment($membership, 'هبة عادل', '+962790001166', '2026-11-14 09:00', [
            'notes' => 'معلومة سريرية لا تعرض في دليل المركز',
        ]);
        $foreign = $this->appointment(DoctorFacility::factory()->create(), 'مريض سري', '+962790001177', '2026-11-14 10:00');

        $this->actingAs($owner, 'facility')
            ->get(route('facility.patients.index', ['patient' => $appointment->id]))
            ->assertOk()
            ->assertSee('الملف التشغيلي للمريض')
            ->assertSee($appointment->patient_name)
            ->assertSee('#'.$appointment->id)
            ->assertDontSee('معلومة سريرية لا تعرض في دليل المركز')
            ->assertDontSee($foreign->patient_name);

        $this->actingAs($owner, 'facility')
            ->get(route('facility.patients.index', ['patient' => $foreign->id]))
            ->assertNotFound();
    }

    public function test_user_without_doctor_authorization_gets_an_empty_directory_without_data_leakage(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-14 08:00', config('thera.schedule_timezone')));
        $facility = Facility::factory()->create();
        $financeUser = FacilityUser::factory()->create([
            'facility_id' => $facility->id,
            'role' => 'finance',
        ]);
        $appointment = $this->appointment(
            DoctorFacility::factory()->create(['facility_id' => $facility->id]),
            'مريض غير مخول',
            '+962790001188',
            '2026-11-14 09:00',
        );

        $this->actingAs($financeUser, 'facility')
            ->get(route('facility.patients.index'))
            ->assertOk()
            ->assertDontSee($appointment->patient_name)
            ->assertSee('لا توجد صلاحية عرض مواعيد لأي طبيب في هذا الحساب.')
            ->assertViewHas('patients', fn ($patients): bool => $patients->total() === 0);
    }

    /** @param array<string, mixed> $attributes */
    private function appointment(
        DoctorFacility $membership,
        string $patientName,
        string $patientPhone,
        string $startsAt,
        array $attributes = [],
    ): DoctorAppointment {
        $start = CarbonImmutable::parse($startsAt, config('thera.schedule_timezone'))->utc();
        $doctorPatientId = $attributes['doctor_patient_id'] ?? DoctorPatient::factory()->create([
            'doctor_id' => $membership->doctor_id,
            'name' => $patientName,
            'phone' => $patientPhone,
        ])->id;

        return DoctorAppointment::factory()->create(array_replace([
            'doctor_id' => $membership->doctor_id,
            'doctor_facility_id' => $membership->id,
            'doctor_patient_id' => $doctorPatientId,
            'patient_name' => $patientName,
            'patient_phone' => $patientPhone,
            'starts_at' => $start,
            'ends_at' => $start->addMinutes(30),
            'status' => 'confirmed',
            'source' => DoctorAppointment::SOURCE_FACILITY,
        ], $attributes));
    }
}
