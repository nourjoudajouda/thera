<?php

namespace Tests\Feature;

use App\Jobs\SendPatientPush;
use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorSchedule;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\Patient;
use App\Models\PatientDelegation;
use App\Models\PatientNotification;
use App\Models\User;
use Database\Seeders\PatientAccountDemoSeeder;
use Illuminate\Foundation\Testing\LazilyRefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use RuntimeException;
use Tests\TestCase;

class PatientAccountDemoSeederTest extends TestCase
{
    use LazilyRefreshDatabase;

    public function test_demo_pages_have_linked_data_without_changing_credentials_verification_or_other_patients(): void
    {
        $this->travelTo(now()->setDate(2026, 11, 26)->setTime(10, 0));
        $patient = $this->prerequisites();
        $user = $patient->user;
        $password = $user->getRawOriginal('password');
        $realSession = $user->createToken('existing real session', ['patient'], now()->addDay())->accessToken;
        $other = Patient::factory()->create(['health_information' => ['allergies' => 'بيانات خاصة بمريض آخر']]);
        $before = $other->fresh()->getAttributes();
        Mail::fake();
        Notification::fake();
        Queue::fake([SendPatientPush::class]);

        $this->seed(PatientAccountDemoSeeder::class);

        $this->assertSame($password, $user->fresh()->getRawOriginal('password'));
        $this->assertNull($patient->fresh()->phone_verified_at);
        $this->assertFalse($patient->fresh()->booking_enabled);
        $this->assertSame('عنوان كتبه المستخدم', $patient->fresh()->address);
        $this->assertSame('حساسية أدخلها المستخدم', $patient->fresh()->health_information['allergies']);
        $this->assertSame('A+', $patient->fresh()->health_information['blood_group']);
        $this->assertSame($before, $other->fresh()->getAttributes());
        $this->assertModelExists($realSession);
        $this->assertSame(3, $user->tokens()->count());
        $this->assertSame(2, $user->tokens()->where('expires_at', '<', now())->count());
        $this->assertSame(5, DoctorAppointment::query()->where('notes', 'like', 'patient-account-demo:%')->count());
        $this->assertSame(0, DoctorAppointment::query()->where('notes', 'like', 'patient-account-demo:%')->where('is_test', false)->count());
        $this->assertDatabaseCount('doctor_payments', 0);
        $this->assertSame(4, PatientNotification::query()->where('user_id', $user->id)->where('push_state', 'skipped')->count());

        $this->actingAs($user, 'sanctum')->getJson('/api/v1/patients')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/family/delegations')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson('/api/v1/patients/'.$patient->public_id.'/appointments')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson('/api/v1/patients/'.$patient->public_id.'/consents')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/doctors?favorite_only=1')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson('/api/v1/patients/'.$patient->public_id.'/records')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson('/api/v1/notifications')->assertOk()->assertJsonCount(4, 'data');
        $this->getJson('/api/v1/patients/'.$patient->public_id.'/reminders')->assertOk()->assertJsonCount(2, 'data');
        $this->assertSame(1, PatientDelegation::query()->where('patient_id', $patient->id)->where('kind', 'adult')->where('status', 'pending')->count());

        $cancelled = DoctorAppointment::query()->where('notes', 'like', 'patient-account-demo:%')->where('status', 'cancelled')->sole();
        $cancelled->updateQuietly(['notes' => 'ملاحظة عدّلها المستخدم']);
        $grant = PatientDelegation::query()->where('user_id', $user->id)->where('status', 'approved')->sole();
        $grant->update(['status' => 'revoked']);
        $notification = PatientNotification::query()->where('user_id', $user->id)->firstOrFail();
        $notification->update(['read_at' => now()]);

        $this->seed(PatientAccountDemoSeeder::class);

        $this->assertSame(5, DoctorAppointment::query()->count());
        $this->assertSame('ملاحظة عدّلها المستخدم', $cancelled->fresh()->notes);
        $this->assertSame('revoked', $grant->fresh()->status);
        $this->assertNotNull($notification->fresh()->read_at);
        $this->assertSame(3, $user->tokens()->count());
        $this->assertDatabaseCount('patient_favorites', 1);
        $this->assertDatabaseCount('patient_doctor_consents', 1);
        $this->assertDatabaseCount('doctor_prescriptions', 1);
        $this->assertDatabaseCount('patient_notifications', 4);
        Mail::assertNothingSent();
        Notification::assertNothingSent();
        Queue::assertNothingPushed();
    }

    public function test_approved_demo_child_inherits_verified_guardian_phone_without_verifying_pending_relatives(): void
    {
        $patient = $this->prerequisites();
        $patient->update(['phone_verified_at' => now(), 'booking_enabled' => true]);
        $this->seed(PatientAccountDemoSeeder::class);

        $approved = PatientDelegation::query()->where('user_id', $patient->user_id)->where('status', 'approved')->sole()->patient;
        $pending = PatientDelegation::query()->where('user_id', $patient->user_id)->where('status', 'pending')->sole()->patient;
        $this->assertTrue($approved->phone_verified_at->equalTo($patient->phone_verified_at));
        $this->assertNull($pending->phone_verified_at);
        $this->actingAs($patient->user, 'sanctum')->getJson('/api/v1/patients')->assertOk()->assertJsonPath('data.1.booking_enabled', true);
    }

    public function test_production_is_rejected_before_any_write(): void
    {
        app()->detectEnvironment(fn (): string => 'production');
        $this->expectException(RuntimeException::class);
        try {
            app(PatientAccountDemoSeeder::class)->run();
        } finally {
            $this->assertDatabaseCount('patients', 0);
            $this->assertDatabaseCount('patient_delegations', 0);
        }
    }

    public function test_unavailable_schedule_rolls_back_the_demo_without_changing_the_doctor_schedule(): void
    {
        $patient = $this->prerequisites();
        $before = $patient->fresh()->getAttributes();
        $schedule = DoctorSchedule::query()->sole();
        $schedule->update(['is_active' => false]);
        $this->expectException(RuntimeException::class);
        try {
            $this->seed(PatientAccountDemoSeeder::class);
        } finally {
            $this->assertSame($before, $patient->fresh()->getAttributes());
            $this->assertFalse($schedule->fresh()->is_active);
            $this->assertDatabaseCount('patient_delegations', 0);
            $this->assertDatabaseCount('patient_favorites', 0);
            $this->assertDatabaseCount('doctor_appointments', 0);
            $this->assertSame(1, Patient::query()->count());
        }
    }

    private function prerequisites(): Patient
    {
        $user = User::factory()->create(['email' => 'patient.demo@thera.test']);
        $patient = Patient::factory()->for($user)->create([
            'address' => 'عنوان كتبه المستخدم', 'health_information' => ['allergies' => 'حساسية أدخلها المستخدم'],
        ]);
        $doctor = Doctor::factory()->create(['email' => 'doctor@thera.test', 'verification_status' => 'verified']);
        $facility = Facility::factory()->create(['is_active' => true, 'bookings_enabled' => true]);
        $membership = DoctorFacility::factory()->create(['doctor_id' => $doctor->id, 'facility_id' => $facility->id]);
        $service = DoctorService::factory()->create(['doctor_facility_id' => $membership->id, 'is_active' => true]);
        $periods = [];
        foreach (range(0, 6) as $weekday) {
            $periods[] = ['weekday' => $weekday, 'start' => '09:00', 'end' => '16:00', 'breaks' => [], 'service_ids' => [$service->id]];
        }
        DoctorSchedule::factory()->create(['doctor_facility_id' => $membership->id, 'periods' => $periods, 'daily_capacity' => 20]);

        return $patient;
    }
}
