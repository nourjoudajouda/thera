<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorSchedule;
use App\Models\DoctorScheduleException;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilitySpecialty;
use App\Models\FacilityUser;
use App\Models\Specialty;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityDoctorControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_receptionist_cannot_update_or_reject_a_doctor_membership_by_direct_request(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $receptionist = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'receptionist',
        ]);
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'طبيب معالج',
            'membership_status' => DoctorFacility::STATUS_PENDING,
        ]);

        $this->actingAs($receptionist, 'facility')
            ->patchJson(route('facility.doctors.update', $membership), [
                'role' => 'طبيب زائر',
                'membership_status' => DoctorFacility::STATUS_ACTIVE,
            ])
            ->assertForbidden();

        $this->deleteJson(route('facility.doctors.destroy', $membership))
            ->assertForbidden();

        $membership->refresh();
        $this->assertSame('طبيب معالج', $membership->role);
        $this->assertSame(DoctorFacility::STATUS_PENDING, $membership->membership_status);
    }

    public function test_doctors_page_requires_facility_authentication(): void
    {
        $this->get(route('facility.doctors.index'))
            ->assertRedirect(route('facility.login'));
    }

    public function test_english_membership_tabs_translate_content_and_preserve_role_values(): void
    {
        $owner = FacilityUser::factory()->create();
        $specialty = Specialty::factory()->create(['name_ar' => 'طب القلب', 'name_en' => 'Cardiology']);
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $owner->facility_id,
            'specialty_id' => $specialty->id,
            'role' => 'طبيب معالج',
        ]);
        $service = DoctorService::factory()->create(['doctor_facility_id' => $membership->id]);
        DoctorSchedule::factory()->create(['doctor_facility_id' => $membership->id, 'periods' => [
            ['weekday' => 0, 'start' => '09:00', 'end' => '12:00', 'breaks' => [], 'service_ids' => [$service->id]],
        ]]);
        DoctorScheduleException::factory()->create([
            'doctor_schedule_id' => $membership->schedule->id,
            'date' => now()->addDay()->toDateString(),
            'type' => 'leave',
        ]);
        DoctorFacilityStaffAuthorization::factory()->create(['doctor_facility_id' => $membership->id]);

        foreach ([
            'summary' => ['Center membership information', 'End doctor relationship with center'],
            'services' => ['Services and prices at the center', 'Link service to doctor'],
            'schedule' => ['Weekly working schedule', 'Sunday', 'Leave', 'Save exception'],
            'staff' => ['Staff authorized to manage appointments', 'View appointments', 'Receptionist'],
        ] as $tab => $labels) {
            $response = $this->actingAs($owner, 'facility')
                ->withSession(['facility_locale' => 'en'])
                ->get(route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => $tab]), ['X-Requested-With' => 'XMLHttpRequest'])
                ->assertOk()
                ->assertSee('<html lang="en" dir="ltr">', false)
                ->assertSee('Doctor membership details')
                ->assertSee('Cardiology')
                ->assertSee('Treating doctor')
                ->assertDontSee('facility_doctors.')
                ->assertDontSee('تفاصيل عضوية الطبيب');

            foreach ($labels as $label) {
                $response->assertSee($label);
            }

            if ($tab === 'summary') {
                $response->assertSee('value="طبيب معالج" selected', false);
            }
        }
    }

    public function test_english_locale_translates_the_doctor_list_specialties_roles_and_dialogs(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $specialty = Specialty::factory()->create(['name_ar' => 'طب القلب', 'name_en' => 'Cardiology']);
        FacilitySpecialty::factory()->create(['facility_id' => $facilityUser->facility_id, 'specialty_id' => $specialty->id]);
        DoctorFacility::factory()->create(['facility_id' => $facilityUser->facility_id, 'role' => 'طبيب معالج']);

        $this->actingAs($facilityUser, 'facility')
            ->withSession(['facility_locale' => 'en'])
            ->get(route('facility.doctors.index'))
            ->assertOk()
            ->assertSee('<html lang="en" dir="ltr">', false)
            ->assertSee('Doctors at the center')
            ->assertSee('Cardiology')
            ->assertSee('Treating doctor')
            ->assertSee('Invite a doctor to join')
            ->assertSee('Edit doctor membership')
            ->assertDontSee('الأطباء داخل المركز');
    }

    public function test_english_locale_returns_translated_membership_validation_and_success_messages(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $membership = DoctorFacility::factory()->create(['facility_id' => $facilityUser->facility_id]);

        $this->actingAs($facilityUser, 'facility')
            ->withSession(['facility_locale' => 'en'])
            ->patchJson(route('facility.doctors.update', $membership), ['role' => 'invalid', 'membership_status' => 'invalid'])
            ->assertUnprocessable()
            ->assertJsonPath('errors.role.0', 'The selected doctor role is invalid.')
            ->assertJsonPath('errors.membership_status.0', 'The selected membership status is invalid.');

        $this->patchJson(route('facility.doctors.update', $membership), ['role' => 'طبيب زائر', 'membership_status' => 'suspended'])
            ->assertOk()
            ->assertJsonPath('message', 'The doctor membership was updated.');

        $this->assertDatabaseHas('doctor_facilities', ['id' => $membership->id, 'role' => 'طبيب زائر', 'membership_status' => 'suspended']);
    }

    public function test_doctors_page_shows_only_the_authenticated_facility_records(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $specialty = Specialty::factory()->create(['name_ar' => 'طب القلب']);
        FacilitySpecialty::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
        ]);
        $ownDoctor = Doctor::factory()->create(['name' => 'د. أحمد من المركز']);
        DoctorFacility::factory()->create([
            'doctor_id' => $ownDoctor->id,
            'facility_id' => $facilityUser->facility_id,
        ]);
        FacilityDoctorInvitation::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
            'name' => 'د. سارة المدعوة',
        ]);
        FacilityDoctorInvitation::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
            'name' => 'د. ليان رفضت الدعوة',
            'status' => FacilityDoctorInvitation::STATUS_REJECTED,
            'responded_at' => now(),
        ]);

        $otherFacility = Facility::factory()->create();
        $otherDoctor = Doctor::factory()->create(['name' => 'د. طبيب مركز آخر']);
        DoctorFacility::factory()->create([
            'doctor_id' => $otherDoctor->id,
            'facility_id' => $otherFacility->id,
        ]);
        FacilityDoctorInvitation::factory()->create([
            'facility_id' => $otherFacility->id,
            'specialty_id' => $specialty->id,
            'name' => 'د. مدعو مركز آخر',
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.doctors.index'))
            ->assertOk()
            ->assertViewHas('memberships', fn ($memberships): bool => $memberships->every(
                fn (DoctorFacility $membership): bool => $membership->facility_id === $facilityUser->facility_id,
            ))
            ->assertViewHas('invitations', fn ($invitations): bool => $invitations->every(
                fn (FacilityDoctorInvitation $invitation): bool => $invitation->facility_id === $facilityUser->facility_id,
            ))
            ->assertSee('الأطباء داخل المركز')
            ->assertSee('د. أحمد من المركز')
            ->assertSee('د. سارة المدعوة')
            ->assertSee('د. ليان رفضت الدعوة')
            ->assertSee('رفضها الطبيب')
            ->assertDontSee('د. مدعو مركز آخر')
            ->assertSee('facility-notifications-toggle')
            ->assertSee('data-facility-ajax', escape: false)
            ->assertHeader('Cache-Control', 'no-store, private');
    }

    public function test_facility_can_update_its_doctor_membership_via_ajax(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'role' => 'طبيب معالج',
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
            'is_public' => true,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->patchJson(route('facility.doctors.update', $membership), [
                'role' => 'طبيب زائر',
                'membership_status' => DoctorFacility::STATUS_SUSPENDED,
                'context' => 'summary',
            ])
            ->assertOk()
            ->assertJson([
                'message' => 'تم تحديث عضوية الطبيب.',
                'refresh' => true,
                'url' => route('facility.doctors.show', ['doctorFacility' => $membership, 'tab' => 'summary']),
            ]);

        $this->assertDatabaseHas('doctor_facilities', [
            'id' => $membership->id,
            'role' => 'طبيب زائر',
            'membership_status' => DoctorFacility::STATUS_SUSPENDED,
            'is_public' => false,
        ]);
        $this->assertDatabaseHas('facility_administrative_events', [
            'facility_id' => $facilityUser->facility_id,
            'actor_facility_user_id' => $facilityUser->id,
            'action' => 'doctor_membership_updated',
            'subject_id' => $membership->id,
        ]);
    }

    public function test_doctor_membership_page_opens_the_operational_summary_by_default(): void
    {
        $facility = Facility::factory()->create([
            'is_active' => true,
            'bookings_enabled' => true,
        ]);
        $facilityUser = FacilityUser::factory()->create(['facility_id' => $facility->id]);
        $doctor = Doctor::factory()->create([
            'name' => 'د. أحمد الخليل',
            'verification_status' => 'verified',
        ]);
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facility->id,
            'doctor_id' => $doctor->id,
            'role' => 'طبيب معالج',
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);
        $service = DoctorService::factory()->create([
            'doctor_facility_id' => $membership->id,
            'is_active' => true,
        ]);
        DoctorSchedule::factory()->create([
            'doctor_facility_id' => $membership->id,
            'periods' => [[
                'weekday' => 0,
                'start' => '09:00',
                'end' => '13:00',
                'breaks' => [],
                'service_ids' => [$service->id],
            ]],
            'daily_capacity' => 8,
            'is_active' => true,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.doctors.show', $membership))
            ->assertOk()
            ->assertViewHas('tab', 'summary')
            ->assertSee('بيانات الارتباط بالمركز')
            ->assertSee('جاهزية الحجز')
            ->assertSee('الطبيب جاهز لاستقبال الحجوزات عبر THERA')
            ->assertSee('تعديل الدور أو حالة العضوية')
            ->assertDontSee('الخدمات والأسعار داخل المركز');
    }

    public function test_membership_update_rejects_an_unapproved_return_context(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'role' => 'طبيب معالج',
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->patchJson(route('facility.doctors.update', $membership), [
                'role' => 'طبيب زائر',
                'membership_status' => DoctorFacility::STATUS_SUSPENDED,
                'context' => 'https://example.com',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('context');

        $this->assertDatabaseHas('doctor_facilities', [
            'id' => $membership->id,
            'role' => 'طبيب معالج',
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);
    }

    public function test_facility_cannot_update_another_facility_membership(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $otherMembership = DoctorFacility::factory()->create([
            'role' => 'طبيب معالج',
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->patchJson(route('facility.doctors.update', $otherMembership), [
                'role' => 'طبيب زائر',
                'membership_status' => DoctorFacility::STATUS_SUSPENDED,
            ])
            ->assertNotFound();

        $this->assertDatabaseHas('doctor_facilities', [
            'id' => $otherMembership->id,
            'role' => 'طبيب معالج',
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);
    }

    public function test_facility_can_reject_a_pending_membership_without_deleting_its_history(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'membership_status' => DoctorFacility::STATUS_PENDING,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->deleteJson(route('facility.doctors.destroy', $membership))
            ->assertOk()
            ->assertJson(['refresh' => true]);

        $this->assertModelExists($membership);
        $this->assertDatabaseHas('doctor_facilities', [
            'id' => $membership->id,
            'membership_status' => DoctorFacility::STATUS_REJECTED,
            'is_public' => false,
        ]);
    }

    public function test_facility_cannot_reject_an_active_membership_through_the_pending_request_action(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->deleteJson(route('facility.doctors.destroy', $membership))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('membership');

        $this->assertDatabaseHas('doctor_facilities', [
            'id' => $membership->id,
            'membership_status' => DoctorFacility::STATUS_ACTIVE,
        ]);
    }

    public function test_doctors_page_escapes_doctor_names(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $doctor = Doctor::factory()->create(['name' => '<script>alert("xss")</script>']);
        DoctorFacility::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'doctor_id' => $doctor->id,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->get(route('facility.doctors.index'))
            ->assertOk()
            ->assertSee('&lt;script&gt;', escape: false)
            ->assertDontSee('<script>alert("xss")</script>', escape: false);
    }
}
