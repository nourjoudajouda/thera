<?php

namespace Tests\Feature\Facility;

use App\Models\Doctor;
use App\Models\DoctorAppointment;
use App\Models\DoctorFacility;
use App\Models\DoctorFacilityStaffAuthorization;
use App\Models\DoctorFacilityStaffAuthorizationEvent;
use App\Models\Facility;
use App\Models\FacilityAdministrativeEvent;
use App\Models\FacilityDocumentPrint;
use App\Models\FacilityUser;
use App\Models\FacilityUserEvent;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FacilityAuditLogControllerTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        $this->travelBack();

        parent::tearDown();
    }

    public function test_audit_log_requires_authentication_and_an_administrative_role(): void
    {
        $facility = Facility::factory()->create();
        $manager = FacilityUser::factory()->create([
            'facility_id' => $facility->id,
            'role' => 'manager',
            'status' => FacilityUser::STATUS_ACTIVE,
        ]);

        $this->get(route('facility.audit-log.index'))->assertRedirect(route('facility.login'));
        $this->actingAs($manager, 'facility')->get(route('facility.audit-log.index'))->assertForbidden();
    }

    public function test_owner_sees_unified_audit_events_with_actor_time_changes_and_reason(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19 14:30', config('thera.schedule_timezone')));
        $facility = Facility::factory()->create(['name' => 'مركز السجل']);
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id, 'name' => 'مدير السجل', 'role' => 'owner']);
        $receptionist = FacilityUser::factory()->create(['facility_id' => $facility->id, 'name' => 'سارة المنفذة', 'role' => 'receptionist']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facility->id]);
        $appointment = DoctorAppointment::factory()->create([
            'doctor_facility_id' => $membership->id,
            'doctor_id' => $membership->doctor_id,
            'patient_name' => 'مريض سجل الانتظار',
        ]);
        $appointment->events()->create([
            'doctor_id' => $appointment->doctor_id,
            'actor_facility_user_id' => $receptionist->id,
            'action' => 'queue_reordered',
            'reason' => 'أولوية تشغيلية معتمدة',
            'before' => ['queue_order' => 3],
            'after' => ['queue_order' => 1, 'revision' => 2],
        ]);
        FacilityUserEvent::factory()->create([
            'facility_user_id' => $receptionist->id,
            'actor_facility_user_id' => $owner->id,
            'event_type' => FacilityUserEvent::TYPE_UPDATED,
            'before_role' => 'receptionist',
            'after_role' => 'manager',
            'before_status' => 'active',
            'after_status' => 'active',
            'created_at' => now()->subMinute(),
        ]);
        $authorization = DoctorFacilityStaffAuthorization::factory()->create([
            'doctor_facility_id' => $membership->id,
            'facility_user_id' => $receptionist->id,
            'granted_by_id' => $owner->id,
        ]);
        DoctorFacilityStaffAuthorizationEvent::factory()->create([
            'doctor_facility_staff_authorization_id' => $authorization->id,
            'actor_facility_user_id' => $owner->id,
            'event_type' => DoctorFacilityStaffAuthorizationEvent::TYPE_UPDATED,
            'before_permissions' => ['view_appointments'],
            'after_permissions' => ['view_appointments', 'manage_waiting_queue'],
            'before_active' => true,
            'after_active' => true,
            'created_at' => now()->subMinutes(2),
        ]);
        $doctor = Doctor::query()->findOrFail($appointment->doctor_id);
        $doctor->update(['name' => 'د. ليان المنفذة']);
        $appointment->events()->create([
            'doctor_id' => $doctor->id,
            'actor_doctor_id' => $doctor->id,
            'action' => 'visit_completed',
            'before' => ['status' => 'confirmed'],
            'after' => ['status' => 'completed'],
            'created_at' => now()->subMinutes(3),
        ]);
        $appointment->events()->create([
            'doctor_id' => $doctor->id,
            'action' => 'created',
            'after' => ['status' => 'confirmed'],
        ]);
        FacilityDocumentPrint::factory()->create([
            'facility_id' => $facility->id,
            'facility_user_id' => $receptionist->id,
            'doctor_appointment_id' => $appointment->id,
            'document_type' => 'prescription',
            'document_id' => 91,
            'document_reference' => 'RX-91',
            'action' => FacilityDocumentPrint::ACTION_PRINT_REQUESTED,
            'patient_name' => $appointment->patient_name,
            'actor_name' => $receptionist->name,
            'occurred_at' => now()->subMinutes(4),
        ]);
        FacilityAdministrativeEvent::factory()->byFacilityUser($owner)->create([
            'action' => 'doctor_termination_scheduled',
            'subject_type' => 'doctor_membership',
            'subject_id' => $membership->id,
            'subject_label' => $doctor->name,
            'reason' => 'إعادة هيكلة التعاقد',
            'before' => ['membership_status' => 'active', 'termination_effective_on' => null],
            'after' => ['membership_status' => 'active', 'termination_effective_on' => '2026-11-30'],
            'occurred_at' => now()->subMinutes(5),
        ]);

        $response = $this->actingAs($owner, 'facility')->get(route('facility.audit-log.index'));

        $response->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertSee('<html lang="ar" dir="rtl" translate="no"', false)
            ->assertSee('النشاطات المسجلة')
            ->assertSee('data-facility-modal-open="facility-audit-appointment-', false)
            ->assertSee('سارة المنفذة')
            ->assertSee('مريض سجل الانتظار')
            ->assertSee('تعديل ترتيب الانتظار')
            ->assertSee('أولوية تشغيلية معتمدة')
            ->assertSee('ترتيب الانتظار')
            ->assertSee('تعديل حساب موظف')
            ->assertSee('تعديل تخويل طبيب')
            ->assertSee('إدارة قائمة الانتظار')
            ->assertSee('د. ليان المنفذة')
            ->assertSee('طبيب')
            ->assertSee('النظام')
            ->assertSee('طلب طباعة مستند')
            ->assertSee('RX-91')
            ->assertSee('جدولة إنهاء علاقة طبيب')
            ->assertSee('إعادة هيكلة التعاقد')
            ->assertSee('تاريخ الإنهاء')
            ->assertSee('2026/11/19')
            ->assertSee('14:30');
        $this->assertSame(7, $response->viewData('events')->total());
    }

    public function test_audit_log_isolates_facilities_and_applies_source_actor_and_date_filters(): void
    {
        $this->travelTo(CarbonImmutable::parse('2026-11-19 10:00', config('thera.schedule_timezone')));
        $facility = Facility::factory()->create();
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id, 'role' => 'owner']);
        $actor = FacilityUser::factory()->create(['facility_id' => $facility->id, 'name' => 'الموظف المطلوب']);
        $otherActor = FacilityUser::factory()->create(['facility_id' => $facility->id, 'name' => 'موظف آخر']);
        FacilityUserEvent::factory()->create(['facility_user_id' => $actor->id, 'actor_facility_user_id' => $actor->id, 'created_at' => now()]);
        FacilityUserEvent::factory()->create(['facility_user_id' => $otherActor->id, 'actor_facility_user_id' => $otherActor->id, 'created_at' => now()->subDay()]);
        $foreignFacility = Facility::factory()->create();
        $foreignUser = FacilityUser::factory()->create(['facility_id' => $foreignFacility->id, 'name' => 'موظف مركز آخر']);
        FacilityUserEvent::factory()->create(['facility_user_id' => $foreignUser->id, 'actor_facility_user_id' => $foreignUser->id, 'created_at' => now()]);

        $response = $this->actingAs($owner, 'facility')->get(route('facility.audit-log.index', [
            'source' => 'staff_account',
            'actor_id' => $actor->id,
            'from' => '2026-11-19',
            'to' => '2026-11-19',
        ]));

        $response->assertOk()
            ->assertSee('الموظف المطلوب')
            ->assertDontSee('موظف مركز آخر');
        $this->assertSame(1, $response->viewData('events')->total());
        $this->assertSame('الموظف المطلوب', $response->viewData('events')->items()[0]['actor_name']);
    }

    public function test_audit_log_escapes_user_supplied_reason(): void
    {
        $facility = Facility::factory()->create();
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id, 'role' => 'owner']);
        $membership = DoctorFacility::factory()->create(['facility_id' => $facility->id]);
        $appointment = DoctorAppointment::factory()->create(['doctor_facility_id' => $membership->id, 'doctor_id' => $membership->doctor_id]);
        $appointment->events()->create([
            'doctor_id' => $appointment->doctor_id,
            'actor_facility_user_id' => $owner->id,
            'action' => 'queue_status_changed',
            'reason' => '<script>alert("audit")</script>',
            'before' => ['queue_status' => null],
            'after' => ['queue_status' => 'late'],
        ]);

        $this->actingAs($owner, 'facility')
            ->get(route('facility.audit-log.index'))
            ->assertOk()
            ->assertSee('&lt;script&gt;', false)
            ->assertDontSee('<script>alert("audit")</script>', false);
    }

    public function test_audit_log_renders_pagination_when_events_exceed_one_page(): void
    {
        $facility = Facility::factory()->create();
        $owner = FacilityUser::factory()->create(['facility_id' => $facility->id, 'role' => 'owner']);
        $staffMember = FacilityUser::factory()->create(['facility_id' => $facility->id]);
        FacilityUserEvent::factory()
            ->count(21)
            ->create([
                'facility_user_id' => $staffMember->id,
                'actor_facility_user_id' => $owner->id,
            ]);

        $firstPage = $this->actingAs($owner, 'facility')
            ->get(route('facility.audit-log.index'))
            ->assertOk()
            ->assertSee('class="fa-table"', false)
            ->assertSee('1–20')
            ->assertSee('من')
            ->assertSee('21')
            ->assertSee('الصفحة 2');

        $this->assertSame(1, $firstPage->viewData('events')->currentPage());
        $this->assertCount(20, $firstPage->viewData('events')->items());

        $secondPage = $this->actingAs($owner, 'facility')
            ->get(route('facility.audit-log.index', ['page' => 2]))
            ->assertOk()
            ->assertSee('21–21');

        $this->assertSame(2, $secondPage->viewData('events')->currentPage());
        $this->assertCount(1, $secondPage->viewData('events')->items());
        $firstPageKeys = array_column($firstPage->viewData('events')->items(), 'event_key');
        $this->assertNotContains($secondPage->viewData('events')->items()[0]['event_key'], $firstPageKeys);
    }

    public function test_pagination_links_navigate_directly_and_preserve_audit_filters(): void
    {
        $owner = FacilityUser::factory()->create(['role' => 'owner']);
        $staffMember = FacilityUser::factory()->create(['facility_id' => $owner->facility_id]);
        FacilityUserEvent::factory()->count(21)->create([
            'facility_user_id' => $staffMember->id,
            'actor_facility_user_id' => $owner->id,
        ]);
        $filters = ['source' => 'staff_account', 'actor_id' => $owner->id];
        $response = $this->actingAs($owner, 'facility')
            ->get(route('facility.audit-log.index', $filters))
            ->assertOk();
        $document = new \DOMDocument;
        @$document->loadHTML('<?xml encoding="utf-8" ?>'.$response->getContent());
        $xpath = new \DOMXPath($document);
        $nextLink = $xpath->query('//nav[contains(@class, "thera-pagination")]//a[@rel="next"]')->item(0);

        $this->assertInstanceOf(\DOMElement::class, $nextLink);
        $this->assertFalse($nextLink->hasAttribute('data-facility-ajax-link'));
        parse_str(parse_url($nextLink->getAttribute('href'), PHP_URL_QUERY), $query);
        $this->assertSame('2', $query['page']);
        $this->assertSame('staff_account', $query['source']);
        $this->assertSame((string) $owner->id, $query['actor_id']);
        $this->get($nextLink->getAttribute('href'))
            ->assertOk()
            ->assertSee('21–21')
            ->assertViewHas('events', fn ($events): bool => $events->currentPage() === 2 && $events->total() === 21);
    }
}
