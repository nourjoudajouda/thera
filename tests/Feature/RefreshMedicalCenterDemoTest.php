<?php

namespace Tests\Feature;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorPayment;
use App\Models\DoctorSchedule;
use App\Models\DoctorService;
use App\Models\FacilityUser;
use Carbon\CarbonImmutable;
use Database\Seeders\MedicalCenterReviewSeeder;
use Illuminate\Filesystem\FilesystemAdapter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use RuntimeException;
use Tests\TestCase;

class RefreshMedicalCenterDemoTest extends TestCase
{
    use RefreshDatabase;

    public function test_preview_leaves_records_and_accounts_unchanged_and_creates_no_backup(): void
    {
        Storage::fake('local');
        [$owner, $membership] = $this->scenario();
        $appointment = DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id]);
        $original = $appointment->refresh()->getAttributes();

        $this->artisan('thera:refresh-center-demo')->assertSuccessful();

        $this->assertSame($original, $appointment->fresh()->getAttributes());
        $this->assertSame([], Storage::disk('local')->allFiles());
        $this->assertSame('center@thera.test', $owner->fresh()->email);
    }

    public function test_refresh_backs_up_old_records_preserves_accounts_and_other_centers_and_creates_a_coherent_workspace(): void
    {
        Storage::fake('local');
        Mail::fake();
        $this->travelTo(CarbonImmutable::parse('2026-11-22 21:00', config('thera.schedule_timezone')));
        [$owner, $membership] = $this->scenario();
        $old = DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id]);
        $oldPayment = DoctorPayment::factory()->create(['doctor_appointment_id' => $old->id]);
        $foreign = DoctorAppointment::factory()->create(['patient_name' => 'Preserved foreign record']);
        $foreignPayment = DoctorPayment::factory()->create(['doctor_appointment_id' => $foreign->id]);
        $foreign->refresh();
        $foreignPayment->refresh();
        $protected = [];
        foreach (['doctors', 'facilities', 'facility_users', 'doctor_facilities', 'doctor_services'] as $table) {
            $protected[$table] = DB::table($table)->orderBy('id')->get()->toJson();
        }

        $this->artisan('thera:refresh-center-demo', ['--apply' => true, '--date' => '2026-11-22'])->assertSuccessful();

        foreach ($protected as $table => $rows) {
            $this->assertSame($rows, DB::table($table)->orderBy('id')->get()->toJson(), $table);
        }
        $this->assertDatabaseMissing('doctor_appointments', ['id' => $old->id]);
        $this->assertDatabaseMissing('doctor_payments', ['id' => $oldPayment->id]);
        $this->assertSame($foreign->getAttributes(), $foreign->fresh()->getAttributes());
        $this->assertSame($foreignPayment->getAttributes(), $foreignPayment->fresh()->getAttributes());
        $backups = collect(Storage::disk('local')->allFiles())->filter(fn (string $path): bool => str_starts_with($path, 'facility-demo-backups/'));
        $this->assertCount(1, $backups);
        $backup = json_decode(Storage::disk('local')->get($backups->first()), true, flags: JSON_THROW_ON_ERROR);
        $this->assertContains($old->id, array_column($backup['tables']['doctor_appointments'], 'id'));
        $this->assertSame(45, DoctorAppointment::where('doctor_facility_id', $membership->id)->count());
        $this->assertSame(0, DB::table('doctor_appointment_events')->where('actor_facility_user_id', $owner->id)->where('created_at', '>', now())->count());
        $this->assertSame(115000, (int) DoctorPayment::where('doctor_id', $membership->doctor_id)->sum('amount_minor'));
        $this->assertDatabaseHas('doctor_payments', ['kind' => 'reversal', 'amount_minor' => -10000]);
        $this->assertDatabaseHas('doctor_payments', ['method' => 'bank_transfer', 'amount_minor' => 10000]);
        $response = $this->actingAs($owner, 'facility')->get(route('facility.reception.index'))->assertOk();
        $this->assertSame(['expected' => 11, 'arrived' => 8, 'waiting' => 5, 'in_visit' => 2, 'completed' => 1], $response->viewData('summary'));
        foreach (['facility.dashboard', 'facility.appointments.index', 'facility.patients.index', 'facility.collections.index', 'facility.documents.index', 'facility.audit-log.index', 'facility.reports.index'] as $route) {
            $this->get(route($route))->assertOk();
        }
        $firstRunIds = DoctorAppointment::where('doctor_facility_id', $membership->id)->pluck('id')->all();
        $this->artisan('thera:refresh-center-demo', ['--apply' => true, '--date' => '2026-11-22'])->assertSuccessful();
        $this->assertSame(45, DoctorAppointment::where('doctor_facility_id', $membership->id)->count());
        $this->assertSame(0, DoctorAppointment::whereIn('id', $firstRunIds)->count());
        $this->assertSame($foreign->getAttributes(), $foreign->fresh()->getAttributes());
        Mail::assertNothingSent();
        $this->travelBack();
    }

    public function test_failed_backup_prevents_deletion(): void
    {
        [, $membership] = $this->scenario();
        $old = DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id]);
        $disk = $this->mock(FilesystemAdapter::class);
        $disk->shouldReceive('put')->once()->andReturn(false);
        Storage::shouldReceive('disk')->with('local')->andReturn($disk);

        try {
            $this->artisan('thera:refresh-center-demo', ['--apply' => true])->run();
            $this->fail('The refresh must refuse an unverified backup.');
        } catch (RuntimeException $exception) {
            $this->assertSame('Backup verification failed. No records were deleted.', $exception->getMessage());
        }
        $this->assertNotNull($old->fresh());
    }

    public function test_command_refuses_to_run_outside_local_and_testing(): void
    {
        $this->app->instance('env', 'production');
        $this->artisan('thera:refresh-center-demo', ['--apply' => true])->assertFailed();
    }

    public function test_visual_review_accounts_cannot_be_seeded_into_the_normal_application_database(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('UI review fixtures require the isolated testing SQLite database.');
        app(MedicalCenterReviewSeeder::class)->run();
    }

    /** @return array{FacilityUser, DoctorFacility} */
    private function scenario(): array
    {
        $owner = FacilityUser::factory()->create(['email' => 'center@thera.test', 'role' => 'owner']);
        $owner->facility->update(['bookings_enabled' => true, 'is_active' => true]);
        $doctor = Doctor::factory()->create(['verification_status' => 'verified', 'account_preferences' => ['require_collection_before_visit' => true]]);
        $membership = DoctorFacility::factory()->create(['facility_id' => $owner->facility_id, 'doctor_id' => $doctor->id]);
        $service = DoctorService::factory()->create(['doctor_facility_id' => $membership->id, 'price_minor' => 10000, 'currency' => 'JOD', 'duration_minutes' => 30, 'is_active' => true]);
        DoctorSchedule::factory()->create(['doctor_facility_id' => $membership->id, 'daily_capacity' => 20, 'is_active' => true, 'periods' => array_map(fn (int $day): array => ['weekday' => $day, 'start' => '08:00', 'end' => '22:00', 'breaks' => [], 'service_ids' => [$service->id]], range(0, 6))]);

        return [$owner, $membership];
    }
}
