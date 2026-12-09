<?php

namespace Tests\Feature;

use App\Models\DiagnosticExamination;
use App\Models\DiagnosticRequest;
use App\Models\DoctorAppointment;
use App\Models\DoctorDiagnosticOrder;
use App\Models\DoctorPatient;
use App\Models\DoctorService;
use App\Models\DoctorVisit;
use App\Models\Facility;
use App\Models\OperationalDepartment;
use App\Models\OperationalDepartmentUser;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class DiagnosticRequestWorkflowTest extends TestCase
{
    use RefreshDatabase;

    private function provider(string $type): OperationalDepartmentUser
    {
        $facility = Facility::factory()->create(['is_active' => true, 'verification_status' => 'verified']);
        $department = OperationalDepartment::factory()->create(['facility_id' => $facility->id, 'type' => $type]);

        return OperationalDepartmentUser::factory()->create([
            'operational_department_id' => $department->id,
            'name' => 'مدير القسم', 'email' => fake()->unique()->safeEmail(),
            'password' => 'Test-only-password9', 'status' => 'active', 'email_verified_at' => now(),
        ]);
    }

    public function test_laboratory_catalog_request_and_tracking_follow_department_reviews(): void
    {
        Storage::fake('local');
        $operator = $this->provider('laboratory');
        $imaging = $this->provider('radiology');
        $patient = Patient::factory()->bookable()->create();
        $url = '/api/v1/patients/'.$patient->public_id.'/diagnostic-requests';
        $this->get(route('department.workspace'))->assertRedirect(route('department.login'));
        $this->post(route('department.login.store'), [
            'email' => $operator->email, 'password' => 'Test-only-password9',
        ])->assertRedirect(route('department.workspace'));
        $this->post(route('department.examinations.store'), [
            'name' => 'تعداد الدم الكامل', 'instructions' => 'يؤكد المختبر تعليمات التحضير', 'requires_order' => false, 'is_active' => true,
        ])->assertRedirect();
        $exam = DiagnosticExamination::sole();

        $data = [
            'department_id' => $operator->operational_department_id, 'examination_id' => $exam->id,
            'request_key' => (string) Str::uuid(), 'source' => 'direct',
        ];
        $this->actingAs($patient->user, 'sanctum')
            ->getJson('/api/v1/diagnostic-departments/'.$operator->operational_department_id.'/examinations')
            ->assertOk()->assertJsonPath('data.0.name', $exam->name);
        $this->postJson($url, [...$data, 'department_id' => $imaging->operational_department_id])->assertNotFound();
        $id = $this->postJson($url, $data)->assertCreated()->assertJsonPath('data.status', 'pending')->json('data.id');
        $this->postJson($url, $data)->assertOk()->assertJsonPath('data.id', $id);
        $this->postJson($url, [...$data, 'notes' => 'طلب مختلف'])->assertConflict();
        $this->assertDatabaseCount('diagnostic_requests', 1);
        $this->getJson($url)->assertOk()->assertJsonPath('data.0.reference', 'LAB-'.$id);
        $this->actingAs(Patient::factory()->bookable()->create()->user, 'sanctum')->getJson($url.'/'.$id)->assertNotFound();

        $update = route('department.requests.update', $id);
        $this->actingAs($imaging, 'department')->get(route('department.workspace'))->assertOk()->assertDontSee($exam->name);
        $this->patch($update, ['status' => 'accepted', 'revision' => 1])->assertNotFound();
        $this->actingAs($operator, 'department')->get(route('department.workspace'))->assertOk()->assertSee($exam->name);
        $this->patch($update, ['status' => 'completed', 'revision' => 1])->assertConflict();
        $this->patch($update, ['status' => 'needs_information', 'revision' => 1, 'response_note' => 'أرفق مستند الطلب'])->assertRedirect();

        $this->actingAs($patient->user, 'sanctum')->getJson($url.'/'.$id)
            ->assertOk()->assertJsonPath('data.status', 'needs_information')->assertJsonPath('data.response_note', 'أرفق مستند الطلب');
        $this->post($url.'/'.$id.'/complete', [
            'revision' => 2, 'notes' => 'مرفق الطلب الطبي', 'proof' => UploadedFile::fake()->image('order.png'),
        ], ['Accept' => 'application/json'])->assertOk()->assertJsonPath('data.status', 'pending')->assertJsonMissingPath('data.attachments');
        $file = DiagnosticRequest::findOrFail($id)->attachments[0];
        Storage::disk('local')->assertExists($file['path']);
        $attachment = route('department.requests.attachment', [$id, $file['id']]);
        $this->actingAs($imaging, 'department')->get($attachment)->assertNotFound();
        $this->actingAs($operator, 'department')->get($attachment)->assertOk()->assertHeader('Content-Type', 'image/png');
        $this->patch($update, ['status' => 'accepted', 'revision' => 2])->assertConflict();
        $this->patch($update, ['status' => 'accepted', 'revision' => 3])->assertRedirect();
        $this->patch($update, ['status' => 'in_progress', 'revision' => 4])->assertRedirect();
        $this->patch($update, ['status' => 'completed', 'revision' => 5])->assertRedirect();

        $this->actingAs($patient->user, 'sanctum')->getJson($url.'/'.$id)
            ->assertOk()->assertJsonPath('data.status', 'completed')->assertJsonPath('data.revision', 6);
    }

    public function test_imaging_exam_requiring_an_order_rejects_direct_requests_and_accepts_a_private_external_attachment(): void
    {
        Storage::fake('local');
        $operator = $this->provider('radiology');
        $department = $operator->department;
        $exam = DiagnosticExamination::factory()->for($department, 'department')->create(['requires_order' => true]);
        $patient = Patient::factory()->bookable()->create();
        $url = '/api/v1/patients/'.$patient->public_id.'/diagnostic-requests';
        $base = ['department_id' => $department->id, 'examination_id' => $exam->id, 'request_key' => (string) Str::uuid()];

        $this->actingAs($patient->user, 'sanctum')->postJson($url, [...$base, 'source' => 'direct'])
            ->assertUnprocessable()->assertJsonValidationErrors('source');
        $this->postJson($url, [...$base, 'source' => 'external'])->assertUnprocessable()->assertJsonValidationErrors('proof');
        $this->post($url, [...$base, 'source' => 'external', 'proof' => UploadedFile::fake()->image('referral.png')], ['Accept' => 'application/json'])
            ->assertCreated()->assertJsonPath('data.department.type', 'radiology')->assertJsonMissingPath('data.attachments');
        $record = DiagnosticRequest::sole();
        Storage::disk('local')->assertExists($record->attachments[0]['path']);
        $this->assertStringStartsWith('RAD-', $this->getJson($url.'/'.$record->id)->json('data.reference'));
    }

    public function test_internal_request_links_only_an_approved_order_for_the_beneficiary_and_kind(): void
    {
        $operator = $this->provider('radiology');
        $department = $operator->department;
        $exam = DiagnosticExamination::factory()->for($department, 'department')->create(['requires_order' => true]);
        $patient = Patient::factory()->bookable()->create();
        $service = DoctorService::factory()->create();
        $doctor = $service->doctorFacility->doctor;
        $file = DoctorPatient::factory()->create(['doctor_id' => $doctor->id, 'patient_id' => $patient->id]);
        $appointment = DoctorAppointment::factory()->create([
            'doctor_id' => $doctor->id, 'doctor_patient_id' => $file->id,
            'doctor_facility_id' => $service->doctor_facility_id, 'arrived_at' => now(),
        ]);
        $visit = DoctorVisit::factory()->create(['doctor_appointment_id' => $appointment->id]);
        $labOrder = DoctorDiagnosticOrder::factory()->for($visit, 'doctorVisit')->create(['kind' => 'lab', 'status' => 'approved', 'approved_at' => now()]);
        $imagingOrder = DoctorDiagnosticOrder::factory()->for($visit, 'doctorVisit')->create(['kind' => 'radiology', 'status' => 'approved', 'approved_at' => now()]);
        $draft = DoctorDiagnosticOrder::factory()->for($visit, 'doctorVisit')->create(['kind' => 'radiology']);
        $data = [
            'department_id' => $department->id, 'examination_id' => $exam->id,
            'request_key' => (string) Str::uuid(), 'source' => 'internal',
        ];
        $url = '/api/v1/patients/'.$patient->public_id.'/diagnostic-requests';
        $this->actingAs($patient->user, 'sanctum')->postJson($url, [...$data, 'order_id' => $labOrder->id])->assertNotFound();
        $this->postJson($url, [...$data, 'order_id' => $draft->id])->assertNotFound();
        $department->update(['accepts_internal_orders' => false]);
        $this->postJson($url, [...$data, 'order_id' => $imagingOrder->id])->assertUnprocessable()->assertJsonValidationErrors('source');
        $department->update(['accepts_internal_orders' => true]);

        $id = $this->postJson($url, [...$data, 'order_id' => $imagingOrder->id])->assertCreated()->json('data.id');
        $this->assertDatabaseHas('diagnostic_requests', ['id' => $id, 'doctor_diagnostic_order_id' => $imagingOrder->id]);
        $this->actingAs($operator, 'department')->get(route('department.requests.order', $id))
            ->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }
}
