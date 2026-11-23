<?php

namespace Database\Seeders;

use App\Models\Doctor;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorSchedule;
use App\Models\DoctorService;
use App\Models\Facility;
use App\Models\FacilityService;
use App\Models\FacilitySpecialty;
use App\Models\FacilityUser;
use App\Models\FacilityVerificationRequest;
use App\Models\OperationalDepartment;
use App\Models\Specialty;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use RuntimeException;

class MedicalCenterReviewSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        if (! app()->environment('testing') || DB::connection()->getDriverName() !== 'sqlite' || basename(DB::connection()->getDatabaseName()) !== 'medical-center-review.sqlite') {
            throw new RuntimeException('UI review fixtures require the isolated testing SQLite database.');
        }
        $facility = Facility::factory()->create(['name' => 'مركز ثيرا لمراجعة الواجهة', 'type' => 'medical_center', 'city' => 'الخليل', 'phone' => '+970599990900', 'email' => 'center@review.thera.test', 'bookings_enabled' => true, 'is_active' => true, 'verification_status' => 'verified']);
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id, 'name' => 'مدير مراجعة الواجهة', 'email' => 'owner@review.thera.test', 'password' => 'Review-only-2026!', 'role' => 'owner']);
        $specialty = Specialty::factory()->create(['name_ar' => 'طب الأسرة', 'name_en' => 'Family medicine']);
        FacilitySpecialty::factory()->create(['facility_id' => $facility->id, 'specialty_id' => $specialty->id]);
        $doctor = Doctor::factory()->create(['name' => 'د. أحمد خليل', 'email' => 'doctor@review.thera.test', 'password' => 'Review-only-2026!', 'verification_status' => 'verified', 'account_preferences' => ['require_collection_before_visit' => true]]);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facility->id, 'doctor_id' => $doctor->id, 'specialty_id' => $specialty->id]);
        $services = [];
        foreach (['استشارة طب الأسرة' => 15000, 'متابعة طبية' => 10000, 'فحص طبي عام' => 12000] as $name => $price) {
            FacilityService::factory()->create(['facility_id' => $facility->id, 'specialty_id' => $specialty->id, 'name' => $name, 'is_active' => true]);
            $services[] = DoctorService::factory()->create(['doctor_facility_id' => $membership->id, 'name' => $name, 'price_minor' => $price, 'currency' => 'JOD', 'duration_minutes' => 30, 'is_active' => true])->id;
        }
        DoctorSchedule::factory()->create(['doctor_facility_id' => $membership->id, 'daily_capacity' => 20, 'is_active' => true, 'periods' => array_map(fn (int $day): array => ['weekday' => $day, 'start' => '08:00', 'end' => '20:00', 'breaks' => [['start' => '13:00', 'end' => '13:30']], 'service_ids' => $services], [0, 1, 2, 3, 4, 6])]);
        foreach (['receptionist' => 'موظف الاستقبال', 'manager' => 'مدير العمليات', 'finance' => 'موظف التحصيل'] as $role => $name) {
            $staff = FacilityUser::factory()->create(['facility_id' => $facility->id, 'name' => $name, 'email' => $role.'@review.thera.test', 'password' => 'Review-only-2026!', 'role' => $role]);
            if ($role === 'receptionist') {
                DoctorFacilityStaffAuthorization::factory()->create(['doctor_facility_id' => $membership->id, 'facility_user_id' => $staff->id, 'permissions' => array_keys(DoctorFacilityStaffAuthorization::PERMISSIONS)]);
            }
        }
        foreach (['laboratory' => 'مختبر المركز التجريبي', 'radiology' => 'قسم الأشعة التجريبي'] as $type => $name) {
            OperationalDepartment::factory()->create(['facility_id' => $facility->id, 'created_by_id' => $owner->id, 'type' => $type, 'name' => $name, 'email' => $type.'@review.thera.test']);
        }
        FacilityVerificationRequest::factory()->submitted()->create(['facility_id' => $facility->id, 'status' => FacilityVerificationRequest::STATUS_APPROVED, 'profile_snapshot' => ['name' => $facility->name], 'decided_at' => now()]);
        app(MedicalCenterWorkspaceSeeder::class)->run($facility->id, now(config('thera.schedule_timezone'))->toDateString());
    }
}
