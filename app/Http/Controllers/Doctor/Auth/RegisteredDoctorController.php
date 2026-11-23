<?php

namespace App\Http\Controllers\Doctor\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Doctor\Auth\RegisterDoctorRequest;
use App\Models\Doctor;
use App\Models\FacilityDoctorInvitation;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class RegisteredDoctorController extends Controller
{
    public function create(): View
    {
        return view('doctor.auth.register');
    }

    public function store(RegisterDoctorRequest $request): RedirectResponse
    {
        return $this->authenticateAndRedirect($request, $this->createDoctor($request));
    }

    public function createFromInvitation(FacilityDoctorInvitation $facilityDoctorInvitation): View
    {
        abort_unless(
            $facilityDoctorInvitation->status === FacilityDoctorInvitation::STATUS_PENDING
            && $facilityDoctorInvitation->doctor_id === null,
            404,
        );

        $facilityDoctorInvitation->loadMissing(['facility:id,name', 'specialty:id,name_ar']);
        $registrationAction = URL::temporarySignedRoute(
            'doctor.invitation-register.store',
            now()->addHours(2),
            ['facilityDoctorInvitation' => $facilityDoctorInvitation->id],
        );

        return view('doctor.auth.register', [
            'invitation' => $facilityDoctorInvitation,
            'registrationAction' => $registrationAction,
        ]);
    }

    public function storeFromInvitation(
        RegisterDoctorRequest $request,
        FacilityDoctorInvitation $facilityDoctorInvitation,
    ): RedirectResponse {
        $doctor = DB::transaction(function () use ($request, $facilityDoctorInvitation): Doctor {
            $invitation = FacilityDoctorInvitation::query()
                ->whereKey($facilityDoctorInvitation->id)
                ->lockForUpdate()
                ->firstOrFail();

            if ($invitation->status !== FacilityDoctorInvitation::STATUS_PENDING || $invitation->doctor_id !== null) {
                throw ValidationException::withMessages([
                    'email' => 'تمت معالجة هذه الدعوة مسبقًا. اطلب من المركز إرسال دعوة جديدة عند الحاجة.',
                ]);
            }

            if (! hash_equals($invitation->email, $request->validated('email'))) {
                throw ValidationException::withMessages([
                    'email' => 'استخدم البريد الإلكتروني الذي استلمت عليه دعوة المركز.',
                ]);
            }

            $doctor = $this->createDoctor($request);
            FacilityDoctorInvitation::query()
                ->whereNull('doctor_id')
                ->where('status', FacilityDoctorInvitation::STATUS_PENDING)
                ->whereRaw('LOWER(email) = ?', [$doctor->email])
                ->update(['doctor_id' => $doctor->id]);

            return $doctor;
        });

        return $this->authenticateAndRedirect($request, $doctor);
    }

    private function createDoctor(RegisterDoctorRequest $request): Doctor
    {
        return Doctor::query()->create([
            ...$request->safe()->only(['name', 'email', 'phone', 'password']),
            'verification_status' => 'profile_incomplete',
            'terms_accepted_at' => now(),
        ]);
    }

    private function authenticateAndRedirect(RegisterDoctorRequest $request, Doctor $doctor): RedirectResponse
    {

        Auth::guard('doctor')->login($doctor);
        $request->session()->regenerate();

        return redirect()->route('doctor.account.professional-profile', ['onboarding' => 1]);
    }
}
