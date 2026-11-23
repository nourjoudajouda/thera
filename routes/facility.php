<?php

use App\Http\Controllers\Facility\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Facility\Auth\RegisteredFacilityController;
use App\Http\Controllers\Facility\FacilityAppointmentController;
use App\Http\Controllers\Facility\FacilityAuditLogController;
use App\Http\Controllers\Facility\FacilityCheckInCodeController;
use App\Http\Controllers\Facility\FacilityCollectionController;
use App\Http\Controllers\Facility\FacilityDashboardController;
use App\Http\Controllers\Facility\FacilityDoctorController;
use App\Http\Controllers\Facility\FacilityDoctorInvitationController;
use App\Http\Controllers\Facility\FacilityDoctorScheduleController;
use App\Http\Controllers\Facility\FacilityDoctorServiceController;
use App\Http\Controllers\Facility\FacilityDoctorStaffAuthorizationController;
use App\Http\Controllers\Facility\FacilityDoctorTerminationController;
use App\Http\Controllers\Facility\FacilityDocumentController;
use App\Http\Controllers\Facility\FacilityDocumentPrintController;
use App\Http\Controllers\Facility\FacilityLanguageController;
use App\Http\Controllers\Facility\FacilityNotificationController;
use App\Http\Controllers\Facility\FacilityOperationalDepartmentController;
use App\Http\Controllers\Facility\FacilityPatientController;
use App\Http\Controllers\Facility\FacilityReceptionController;
use App\Http\Controllers\Facility\FacilityReceptionQueueController;
use App\Http\Controllers\Facility\FacilityReportController;
use App\Http\Controllers\Facility\FacilityScheduleAppointmentController;
use App\Http\Controllers\Facility\FacilityScheduleController;
use App\Http\Controllers\Facility\FacilitySearchController;
use App\Http\Controllers\Facility\FacilityServiceManagementController;
use App\Http\Controllers\Facility\FacilityShellController;
use App\Http\Controllers\Facility\FacilityTestNotificationController;
use App\Http\Controllers\Facility\FacilityUserController;
use App\Http\Controllers\Facility\FacilityWaitingQueueController;
use App\Http\Controllers\Facility\Onboarding\FacilityProfileController;
use App\Http\Controllers\Facility\Onboarding\FacilityServiceController;
use App\Http\Controllers\Facility\Onboarding\FacilityServicesStepController;
use App\Http\Controllers\Facility\Onboarding\FacilityServiceStatusController;
use App\Http\Controllers\Facility\Onboarding\FacilitySpecialtyController;
use App\Http\Controllers\Facility\Onboarding\FacilityVerificationController;
use Illuminate\Support\Facades\Route;

Route::prefix('medical-center')->name('facility.')->middleware('facility.locale')->group(function (): void {
    Route::middleware('guest:facility')->group(function (): void {
        Route::get('login', [AuthenticatedSessionController::class, 'create'])->name('login');
        Route::post('login', [AuthenticatedSessionController::class, 'store'])->name('login.store');
        Route::get('register', [RegisteredFacilityController::class, 'create'])->name('register');
        Route::post('register', [RegisteredFacilityController::class, 'store'])->name('register.store');
    });

    Route::middleware(['auth:facility', 'facility.active'])->group(function (): void {
        Route::post('language', FacilityLanguageController::class)
            ->middleware('throttle:20,1')
            ->name('language.update');
        Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])->name('logout');
        Route::get('shell/notifications', [FacilityShellController::class, 'notifications'])
            ->middleware('throttle:60,1')
            ->name('shell.notifications');
        Route::get('shell/search', FacilitySearchController::class)
            ->middleware('throttle:120,1')
            ->name('shell.search');
        Route::post('shell/notifications/read', [FacilityShellController::class, 'readNotifications'])
            ->middleware('throttle:30,1')
            ->name('shell.notifications.read');
        Route::get('/', FacilityDashboardController::class)->name('dashboard');
        Route::get('reports/{report}/export', [FacilityReportController::class, 'export'])
            ->whereIn('report', ['appointments', 'visits', 'collections', 'balances'])->middleware('throttle:10,1')->name('reports.export');
        Route::get('reports/{report?}', [FacilityReportController::class, 'index'])
            ->whereIn('report', ['appointments', 'visits', 'collections', 'balances'])->name('reports.index');
        Route::get('notifications', [FacilityNotificationController::class, 'index'])->name('notifications.index');
        Route::post('notifications/test-deliveries', FacilityTestNotificationController::class)
            ->middleware('throttle:10,1')
            ->name('notifications.test-deliveries.store');
        Route::get('operational-departments', [FacilityOperationalDepartmentController::class, 'index'])->name('operational-departments.index');
        Route::post('operational-departments', [FacilityOperationalDepartmentController::class, 'store'])->name('operational-departments.store');
        Route::put('operational-departments/{operationalDepartment}', [FacilityOperationalDepartmentController::class, 'update'])->name('operational-departments.update');
        Route::post('notifications/{notification}/read', [FacilityNotificationController::class, 'read'])
            ->middleware('throttle:60,1')
            ->name('notifications.read');
        Route::get('services', FacilityServiceManagementController::class)->name('services.index');
        Route::get('schedules', FacilityScheduleController::class)->name('schedules.index');
        Route::get('patients', FacilityPatientController::class)->name('patients.index');
        Route::get('collections', [FacilityCollectionController::class, 'index'])->name('collections.index');
        Route::post('collections/{doctorAppointment}', [FacilityCollectionController::class, 'store'])->name('collections.store');
        Route::post('collections/payments/{doctorPayment}/reverse', [FacilityCollectionController::class, 'reverse'])->name('collections.reverse');
        Route::get('collections/payments/{doctorPayment}/transfer-proof', [FacilityCollectionController::class, 'transferProof'])->name('collections.transfer-proof');
        Route::get('collections/receipts/{doctorPayment}', [FacilityCollectionController::class, 'receipt'])->name('collections.receipt');
        Route::get('appointments', [FacilityAppointmentController::class, 'index'])->name('appointments.index');
        Route::get('appointments/availability', [FacilityAppointmentController::class, 'availability'])->name('appointments.availability');
        Route::get('appointments/patient-lookup', [FacilityAppointmentController::class, 'patientLookup'])->name('appointments.patient-lookup');
        Route::get('appointments/thera-patients', [FacilityAppointmentController::class, 'theraPatients'])
            ->middleware('throttle:30,1')
            ->name('appointments.thera-patients');
        Route::post('appointments', [FacilityAppointmentController::class, 'store'])->name('appointments.store');
        Route::put('appointments/{doctorAppointment}', [FacilityAppointmentController::class, 'update'])->name('appointments.update');
        Route::patch('appointments/{doctorAppointment}/status', [FacilityAppointmentController::class, 'status'])->name('appointments.status');
        Route::get('reception', FacilityReceptionController::class)->name('reception.index');
        Route::get('check-in-code', FacilityCheckInCodeController::class)->name('check-in-code.show');
        Route::post('reception/{doctorAppointment}/queue', [FacilityReceptionQueueController::class, 'store'])->name('reception.queue.store');
        Route::patch('reception/{doctorAppointment}/waiting-queue', [FacilityWaitingQueueController::class, 'update'])->name('reception.waiting-queue.update');
        Route::get('documents', FacilityDocumentController::class)->name('documents.index');
        Route::prefix('documents')->name('documents.')->group(function (): void {
            Route::get('visits/{doctorVisit}/print', [FacilityDocumentPrintController::class, 'showVisit'])->name('visits.print');
            Route::post('visits/{doctorVisit}/print', [FacilityDocumentPrintController::class, 'storeVisit'])->middleware('throttle:20,1')->name('visits.print.store');
            Route::get('prescriptions/{doctorPrescription}/print', [FacilityDocumentPrintController::class, 'showPrescription'])->name('prescriptions.print');
            Route::post('prescriptions/{doctorPrescription}/print', [FacilityDocumentPrintController::class, 'storePrescription'])->middleware('throttle:20,1')->name('prescriptions.print.store');
            Route::get('orders/{doctorDiagnosticOrder}/print', [FacilityDocumentPrintController::class, 'showOrder'])->name('orders.print');
            Route::post('orders/{doctorDiagnosticOrder}/print', [FacilityDocumentPrintController::class, 'storeOrder'])->middleware('throttle:20,1')->name('orders.print.store');
        });
        Route::get('staff', [FacilityUserController::class, 'index'])->name('staff.index');
        Route::get('audit-log', FacilityAuditLogController::class)->name('audit-log.index');
        Route::post('staff', [FacilityUserController::class, 'store'])->name('staff.store');
        Route::put('staff/{facilityUser}', [FacilityUserController::class, 'update'])->name('staff.update');

        Route::get('doctors', [FacilityDoctorController::class, 'index'])->name('doctors.index');
        Route::get('doctors/{doctorFacility}', [FacilityDoctorController::class, 'show'])->name('doctors.show');
        Route::patch('doctors/{doctorFacility}', [FacilityDoctorController::class, 'update'])->name('doctors.update');
        Route::delete('doctors/{doctorFacility}', [FacilityDoctorController::class, 'destroy'])->name('doctors.destroy');
        Route::post('doctors/{doctorFacility}/termination', [FacilityDoctorTerminationController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('doctors.termination.store');
        Route::post('doctors/{doctorFacility}/services', [FacilityDoctorServiceController::class, 'store'])
            ->name('doctors.services.store');
        Route::put('doctors/{doctorFacility}/services/{doctorService}', [FacilityDoctorServiceController::class, 'update'])
            ->name('doctors.services.update');
        Route::delete('doctors/{doctorFacility}/services/{doctorService}', [FacilityDoctorServiceController::class, 'destroy'])
            ->name('doctors.services.destroy');
        Route::post('doctors/{doctorFacility}/staff-authorizations', [FacilityDoctorStaffAuthorizationController::class, 'store'])
            ->name('doctors.staff-authorizations.store');
        Route::put('doctors/{doctorFacility}/staff-authorizations/{doctorFacilityStaffAuthorization}', [FacilityDoctorStaffAuthorizationController::class, 'update'])
            ->name('doctors.staff-authorizations.update');
        Route::delete('doctors/{doctorFacility}/staff-authorizations/{doctorFacilityStaffAuthorization}', [FacilityDoctorStaffAuthorizationController::class, 'destroy'])
            ->name('doctors.staff-authorizations.destroy');
        Route::post('doctors/{doctorFacility}/schedule', [FacilityDoctorScheduleController::class, 'store'])
            ->name('doctors.schedule.store');
        Route::post('doctors/{doctorFacility}/schedule/appointments/{doctorAppointment}', FacilityScheduleAppointmentController::class)
            ->name('doctors.schedule.appointments.resolve');
        Route::post('doctors/{doctorFacility}/schedule/exceptions', [FacilityDoctorScheduleController::class, 'storeException'])
            ->name('doctors.schedule.exceptions.store');
        Route::put('doctors/{doctorFacility}/schedule/exceptions/{doctorScheduleException}', [FacilityDoctorScheduleController::class, 'updateException'])
            ->name('doctors.schedule.exceptions.update');
        Route::delete('doctors/{doctorFacility}/schedule/exceptions/{doctorScheduleException}', [FacilityDoctorScheduleController::class, 'destroyException'])
            ->name('doctors.schedule.exceptions.destroy');
        Route::post('doctor-invitations', [FacilityDoctorInvitationController::class, 'store'])
            ->middleware('throttle:10,1')
            ->name('doctor-invitations.store');
        Route::delete('doctor-invitations/{facilityDoctorInvitation}', [FacilityDoctorInvitationController::class, 'destroy'])
            ->name('doctor-invitations.destroy');

        Route::prefix('onboarding')->name('onboarding.')->group(function (): void {
            Route::get('profile', [FacilityProfileController::class, 'edit'])->name('profile.edit');
            Route::put('profile', [FacilityProfileController::class, 'update'])->name('profile.update');
            Route::get('services', FacilityServicesStepController::class)->name('services.edit');
            Route::post('specialties', [FacilitySpecialtyController::class, 'store'])->name('specialties.store');
            Route::delete('specialties/{facilitySpecialty}', [FacilitySpecialtyController::class, 'destroy'])->name('specialties.destroy');
            Route::post('services', [FacilityServiceController::class, 'store'])->name('services.store');
            Route::put('services/{facilityService}', [FacilityServiceController::class, 'update'])->name('services.update');
            Route::patch('services/{facilityService}/status', FacilityServiceStatusController::class)->name('services.status');
            Route::delete('services/{facilityService}', [FacilityServiceController::class, 'destroy'])->name('services.destroy');
            Route::get('documents', [FacilityVerificationController::class, 'edit'])->name('verification.edit');
            Route::put('documents', [FacilityVerificationController::class, 'updateDetails'])->name('verification.details.update');
            Route::post('documents/upload', [FacilityVerificationController::class, 'storeDocument'])
                ->middleware('throttle:10,1')
                ->name('verification.documents.store');
            Route::delete('documents/{documentType}', [FacilityVerificationController::class, 'destroyDocument'])
                ->name('verification.documents.destroy');
            Route::get('requests/{facilityVerificationRequest}/documents/{documentType}', [FacilityVerificationController::class, 'download'])
                ->name('verification.documents.download');
            Route::post('submit', [FacilityVerificationController::class, 'submit'])
                ->middleware('throttle:5,1')
                ->name('verification.submit');
            Route::get('status', [FacilityVerificationController::class, 'status'])->name('verification.status');
            Route::post('restart', [FacilityVerificationController::class, 'restart'])
                ->middleware('throttle:5,1')
                ->name('verification.restart');
        });
    });
});

Route::get('department-invitations/{invitation}', [FacilityOperationalDepartmentController::class, 'showInvitation'])->name('operational-department-invitations.show');
Route::post('department-invitations/{invitation}', [FacilityOperationalDepartmentController::class, 'acceptInvitation'])->middleware('throttle:10,1')->name('operational-department-invitations.accept');
