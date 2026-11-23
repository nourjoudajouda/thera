<?php

namespace App\Providers;

use App\Models\DoctorAchievement;
use App\Models\DoctorAppointment;
use App\Models\DoctorAppointmentEvent;
use App\Models\DoctorCredential;
use App\Models\DoctorDiagnosticOrder;
use App\Models\DoctorExternalReport;
use App\Models\DoctorFacility;
use App\Models\DoctorPrescription;
use App\Models\DoctorReferral;
use App\Models\DoctorSpecialty;
use App\Models\DoctorVerificationRequest;
use App\Models\DoctorVisit;
use App\Models\FacilityProposal;
use App\Models\FacilityUser;
use App\Models\FacilityVerificationRequest;
use App\Models\Medication;
use App\Observers\DoctorAppointmentEventObserver;
use App\Observers\DoctorDiagnosticOrderObserver;
use App\Observers\DoctorPrescriptionObserver;
use App\Services\PatientNotificationPublisher;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\View\View as ViewInstance;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        DoctorAppointmentEvent::observe(DoctorAppointmentEventObserver::class);
        DoctorPrescription::observe(DoctorPrescriptionObserver::class);
        DoctorDiagnosticOrder::observe(DoctorDiagnosticOrderObserver::class);
        DoctorAppointment::saved(fn ($a) => app(PatientNotificationPublisher::class)->appointment($a));
        foreach ([DoctorVisit::class => 'visit', DoctorPrescription::class => 'prescription', DoctorDiagnosticOrder::class => 'order', DoctorReferral::class => 'referral', DoctorExternalReport::class => 'report'] as $model => $type) {
            $model::saved(fn ($document) => app(PatientNotificationPublisher::class)->document($document, $type));
        }
        RateLimiter::for('patient-api', fn (Request $request) => Limit::perMinute(60)->by('patient-api|'.($request->user()?->id ?? $request->ip())));
        RateLimiter::for('patient-sensitive', function (Request $request) {
            $identity = $request->input('email', (string) ($request->user()?->id ?? ''));

            return Limit::perMinute(5)->by('patient-sensitive|'.$request->path().'|'.$request->ip().'|'.(is_string($identity) ? mb_strtolower($identity) : 'invalid'));
        });
        ResetPassword::createUrlUsing(fn (object $doctor, string $token): string => route('doctor.password.reset', [
            'token' => $token,
            'email' => $doctor->getEmailForPasswordReset(),
        ]));

        View::composer('facility.partials.topbar', function (ViewInstance $view): void {
            $facilityUser = auth('facility')->user();
            $actions = [];
            if ($facilityUser instanceof FacilityUser && $facilityUser->status === FacilityUser::STATUS_ACTIVE) {
                if ($facilityUser->canManageAllFacilityAppointments() || $facilityUser->accessibleDoctorFacilityIds('create_appointments') !== []) {
                    $actions[] = ['key' => 'appointment', 'icon' => 'calendar_add_on', 'label' => __('facility.appointments.new_appointment'), 'url' => route('facility.appointments.index', ['quick_add' => 'appointment'])];
                }
                if ($facilityUser->canManageFacilityDoctors()) {
                    $actions[] = ['key' => 'doctor', 'icon' => 'stethoscope', 'label' => __('facility.topbar.invite_doctor'), 'url' => route('facility.doctors.index', ['quick_add' => 'doctor'])];
                }
                if ($facilityUser->canManageFacilityUsers()) {
                    $actions[] = ['key' => 'staff', 'icon' => 'person_add', 'label' => __('إضافة موظف'), 'url' => route('facility.staff.index', ['quick_add' => 'staff'])];
                }
                if ($facilityUser->canManageFacilityServices()) {
                    $actions[] = ['key' => 'service', 'icon' => 'medical_services', 'label' => __('إضافة خدمة'), 'url' => route('facility.services.index', ['quick_add' => 'service'])];
                }
            }
            $view->with('facilityQuickActions', $actions);
        });

        View::composer('admin.layouts.app', function (ViewInstance $view): void {
            $view->with('adminPendingApprovalCount',
                DoctorVerificationRequest::query()->where('status', DoctorVerificationRequest::STATUS_SUBMITTED)->count()
                + FacilityVerificationRequest::query()->where('status', FacilityVerificationRequest::STATUS_SUBMITTED)->count()
                + DoctorSpecialty::query()->where('verification_status', DoctorSpecialty::STATUS_PENDING)->count()
                + DoctorCredential::query()->where('verification_status', DoctorCredential::STATUS_PENDING)->count()
                + DoctorAchievement::query()->where('verification_status', DoctorAchievement::STATUS_PENDING)->count()
                + DoctorFacility::query()->where('membership_status', DoctorFacility::STATUS_PENDING)->count()
                + FacilityProposal::query()->where('status', FacilityProposal::STATUS_PENDING)->count()
                + Medication::query()->where('status', 'pending')->count(),
            );
        });
    }
}
