<?php

namespace Tests\Feature;

use App\Models\Facility;
use App\Models\OperationalDepartment;
use App\Models\Patient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PatientDiagnosticDepartmentTest extends TestCase
{
    use RefreshDatabase;

    public function test_directory_returns_only_active_diagnostic_departments_at_verified_facilities(): void
    {
        $url = '/api/v1/diagnostic-departments';
        $this->getJson($url.'?type=laboratory')->assertUnauthorized();

        $facility = Facility::factory()->create([
            'city' => 'نابلس', 'is_active' => true, 'verification_status' => 'verified',
            'photo_path' => 'facility-photos/building.png',
        ]);
        $other = Facility::factory()->create(['city' => 'رام الله', 'is_active' => true, 'verification_status' => 'verified']);
        $unverified = Facility::factory()->create(['is_active' => true, 'verification_status' => 'profile_incomplete']);
        $lab = OperationalDepartment::factory()->create(['facility_id' => $facility->id, 'type' => 'laboratory']);
        $imaging = OperationalDepartment::factory()->create(['facility_id' => $facility->id, 'type' => 'radiology']);
        OperationalDepartment::factory()->create(['facility_id' => $facility->id, 'type' => 'pharmacy']);
        OperationalDepartment::factory()->create(['facility_id' => $other->id, 'type' => 'laboratory', 'is_active' => false]);
        OperationalDepartment::factory()->create(['facility_id' => $unverified->id, 'type' => 'laboratory']);

        $this->actingAs(Patient::factory()->create()->user, 'sanctum');
        $this->getJson($url.'?type=laboratory')->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $lab->id)
            ->assertJsonPath('data.0.photo_url', $facility->photoUrl())
            ->assertJsonPath('meta.cities', ['نابلس'])
            ->assertJsonMissingPath('data.0.email')
            ->assertJsonMissingPath('data.0.created_by_id');
        $this->getJson($url.'?type=laboratory&city='.urlencode('رام الله'))->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'?type=radiology&facility_id='.$facility->id)->assertOk()->assertJsonPath('data.0.id', $imaging->id);
        $this->getJson($url.'?type=radiology&facility_id='.$other->id)->assertOk()->assertJsonCount(0, 'data');
        $this->getJson($url.'?type=pharmacy')->assertUnprocessable()->assertJsonValidationErrors('type');
    }
}
