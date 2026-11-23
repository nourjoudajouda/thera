<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\DoctorSpecialty;
use App\Models\Facility;
use App\Models\FacilityDoctorInvitation;
use App\Models\FacilitySpecialty;
use App\Models\FacilityUser;
use App\Models\Specialty;
use App\Notifications\UnregisteredDoctorFacilityInvitation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Notifications\SendQueuedNotifications;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class FacilityDoctorInvitationControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_facility_can_invite_a_registered_doctor_using_canonical_account_data(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $specialty = $this->assignSpecialty($facilityUser);
        $doctor = Doctor::factory()->create([
            'name' => 'د. ليان المسجلة',
            'email' => 'registered-doctor@example.test',
        ]);
        Queue::fake();

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctor-invitations.store'), [
                'doctor_id' => $doctor->id,
                'name' => 'اسم لا يجب اعتماده',
                'email' => 'spoofed@example.test',
                'specialty_id' => $specialty->id,
                'role' => 'طبيب معالج',
            ])
            ->assertOk()
            ->assertJson([
                'message' => 'تم إنشاء دعوة الطبيب وباتت بانتظار قبوله.',
                'refresh' => true,
            ]);

        $this->assertDatabaseHas('facility_doctor_invitations', [
            'facility_id' => $facilityUser->facility_id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $specialty->id,
            'name' => 'د. ليان المسجلة',
            'email' => 'registered-doctor@example.test',
            'status' => FacilityDoctorInvitation::STATUS_PENDING,
        ]);
        Queue::assertNothingPushed();
    }

    public function test_facility_can_invite_an_unregistered_doctor_by_email(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $facilityUser->facility->update(['name' => 'مركز ثيرا الطبي']);
        $specialty = $this->assignSpecialty($facilityUser);
        $specialty->update(['name_ar' => 'طب الأسرة']);
        Queue::fake();

        $response = $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctor-invitations.store'), [
                'name' => '  د. نور الجديدة  ',
                'email' => '  NEW-DOCTOR@EXAMPLE.TEST ',
                'specialty_id' => $specialty->id,
                'role' => 'طبيب زائر',
            ])
            ->assertOk()
            ->assertJsonPath('message', 'تم إنشاء الدعوة وإرسال رابط التسجيل إلى بريد الطبيب.');

        $this->assertDatabaseHas('facility_doctor_invitations', [
            'facility_id' => $facilityUser->facility_id,
            'doctor_id' => null,
            'name' => 'د. نور الجديدة',
            'email' => 'new-doctor@example.test',
            'role' => 'طبيب زائر',
        ]);
        $invitation = FacilityDoctorInvitation::query()->sole();
        Queue::assertPushed(SendQueuedNotifications::class, function (SendQueuedNotifications $job) use ($invitation, $response): bool {
            $notification = $job->notification;
            $this->assertInstanceOf(UnregisteredDoctorFacilityInvitation::class, $notification);
            $this->assertTrue($job->shouldBeEncrypted);
            $this->assertTrue($job->afterCommit);
            $this->assertSame('doctor-invitations', $job->queue);
            $this->assertSame('new-doctor@example.test', $job->notifiables->sole()->routeNotificationFor('mail'));
            $mail = $notification->toMail($job->notifiables->sole());
            $rendered = $mail->render();
            $this->assertStringContainsString('مركز ثيرا الطبي', $rendered);
            $this->assertStringContainsString('طب الأسرة', $rendered);
            $this->assertStringContainsString('طبيب زائر', $rendered);
            $this->assertTrue(URL::hasValidSignature(Request::create($mail->actionUrl)));
            $this->assertStringContainsString('/doctor/invitations/'.$invitation->id.'/register', $mail->actionUrl);
            $response->assertDontSee($mail->actionUrl);

            return true;
        });
        Queue::assertPushed(SendQueuedNotifications::class, 1);
    }

    public function test_registered_doctor_primary_specialty_is_added_to_facility_and_used_by_invitation(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $facilitySpecialty = $this->assignSpecialty($facilityUser);
        $doctor = Doctor::factory()->create();
        $primarySpecialty = Specialty::factory()->create(['name_ar' => 'طب الأسرة']);
        DoctorSpecialty::factory()->verified()->create([
            'doctor_id' => $doctor->id,
            'specialty_id' => $primarySpecialty->id,
            'type' => DoctorSpecialty::TYPE_PRIMARY,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctor-invitations.store'), [
                'doctor_id' => $doctor->id,
                'specialty_id' => $primarySpecialty->id,
                'role' => 'طبيب معالج',
            ])
            ->assertOk();

        $this->assertDatabaseHas('facility_specialties', [
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $primarySpecialty->id,
        ]);
        $this->assertDatabaseHas('facility_doctor_invitations', [
            'facility_id' => $facilityUser->facility_id,
            'doctor_id' => $doctor->id,
            'specialty_id' => $primarySpecialty->id,
        ]);
        $this->assertDatabaseHas('facility_specialties', [
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $facilitySpecialty->id,
        ]);
    }

    public function test_registered_doctor_invitation_rejects_a_specialty_different_from_primary_profile(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $differentSpecialty = $this->assignSpecialty($facilityUser);
        $doctor = Doctor::factory()->create();
        $primarySpecialty = Specialty::factory()->create(['name_ar' => 'طب الأسرة']);
        DoctorSpecialty::factory()->create([
            'doctor_id' => $doctor->id,
            'specialty_id' => $primarySpecialty->id,
            'type' => DoctorSpecialty::TYPE_PRIMARY,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctor-invitations.store'), [
                'doctor_id' => $doctor->id,
                'specialty_id' => $differentSpecialty->id,
                'role' => 'طبيب معالج',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('specialty_id')
            ->assertJsonPath('errors.specialty_id.0', 'يجب اعتماد التخصص الأساسي المسجّل في ملف الطبيب.');

        $this->assertDatabaseCount('facility_doctor_invitations', 0);
    }

    public function test_invitation_requires_a_specialty_assigned_to_the_facility(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $otherSpecialty = Specialty::factory()->create();

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctor-invitations.store'), [
                'name' => 'د. خارج التخصصات',
                'email' => 'outside@example.test',
                'specialty_id' => $otherSpecialty->id,
                'role' => 'طبيب معالج',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('specialty_id');

        $this->assertDatabaseCount('facility_doctor_invitations', 0);
    }

    public function test_facility_cannot_create_a_duplicate_pending_invitation(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $specialty = $this->assignSpecialty($facilityUser);
        FacilityDoctorInvitation::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
            'email' => 'duplicate@example.test',
            'status' => FacilityDoctorInvitation::STATUS_PENDING,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctor-invitations.store'), [
                'name' => 'د. مكررة',
                'email' => 'duplicate@example.test',
                'specialty_id' => $specialty->id,
                'role' => 'طبيب معالج',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('email');

        $this->assertDatabaseCount('facility_doctor_invitations', 1);
    }

    public function test_facility_cannot_invite_a_doctor_who_is_already_a_member(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $specialty = $this->assignSpecialty($facilityUser);
        $membership = DoctorFacility::factory()->create([
            'facility_id' => $facilityUser->facility_id,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->postJson(route('facility.doctor-invitations.store'), [
                'doctor_id' => $membership->doctor_id,
                'specialty_id' => $specialty->id,
                'role' => 'طبيب معالج',
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('doctor_id');
    }

    public function test_facility_can_cancel_its_pending_invitation_without_deleting_history(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $specialty = $this->assignSpecialty($facilityUser);
        $invitation = FacilityDoctorInvitation::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
            'status' => FacilityDoctorInvitation::STATUS_PENDING,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->deleteJson(route('facility.doctor-invitations.destroy', $invitation))
            ->assertOk()
            ->assertJson(['refresh' => true]);

        $this->assertModelExists($invitation);
        $this->assertDatabaseHas('facility_doctor_invitations', [
            'id' => $invitation->id,
            'status' => FacilityDoctorInvitation::STATUS_CANCELLED,
        ]);
        $this->assertNotNull($invitation->fresh()?->responded_at);
        $this->assertDatabaseHas('facility_administrative_events', [
            'facility_id' => $facilityUser->facility_id,
            'actor_facility_user_id' => $facilityUser->id,
            'action' => 'doctor_invitation_cancelled',
            'subject_id' => $invitation->id,
        ]);
    }

    public function test_facility_cannot_cancel_another_facility_invitation(): void
    {
        $facilityUser = FacilityUser::factory()->create();
        $otherFacility = Facility::factory()->create();
        $specialty = Specialty::factory()->create();
        $invitation = FacilityDoctorInvitation::factory()->create([
            'facility_id' => $otherFacility->id,
            'specialty_id' => $specialty->id,
            'status' => FacilityDoctorInvitation::STATUS_PENDING,
        ]);

        $this->actingAs($facilityUser, 'facility')
            ->deleteJson(route('facility.doctor-invitations.destroy', $invitation))
            ->assertNotFound();

        $this->assertDatabaseHas('facility_doctor_invitations', [
            'id' => $invitation->id,
            'status' => FacilityDoctorInvitation::STATUS_PENDING,
        ]);
    }

    public function test_receptionist_cannot_create_or_cancel_doctor_invitations_by_direct_request(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $receptionist = FacilityUser::factory()->create([
            'facility_id' => $owner->facility_id,
            'role' => 'receptionist',
        ]);
        $specialty = $this->assignSpecialty($owner);
        $invitation = FacilityDoctorInvitation::factory()->create([
            'facility_id' => $owner->facility_id,
            'specialty_id' => $specialty->id,
            'status' => FacilityDoctorInvitation::STATUS_PENDING,
        ]);

        $this->actingAs($receptionist, 'facility')
            ->postJson(route('facility.doctor-invitations.store'), [
                'name' => 'د. غير مخول',
                'email' => 'unauthorized@example.test',
                'specialty_id' => $specialty->id,
                'role' => 'طبيب معالج',
            ])
            ->assertForbidden();

        $this->deleteJson(route('facility.doctor-invitations.destroy', $invitation))
            ->assertForbidden();

        $this->assertDatabaseMissing('facility_doctor_invitations', ['email' => 'unauthorized@example.test']);
        $this->assertSame(FacilityDoctorInvitation::STATUS_PENDING, $invitation->fresh()?->status);
    }

    private function assignSpecialty(FacilityUser $facilityUser): Specialty
    {
        $specialty = Specialty::factory()->create();
        FacilitySpecialty::factory()->create([
            'facility_id' => $facilityUser->facility_id,
            'specialty_id' => $specialty->id,
        ]);

        return $specialty;
    }
}
