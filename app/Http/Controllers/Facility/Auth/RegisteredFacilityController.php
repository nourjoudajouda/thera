<?php

namespace App\Http\Controllers\Facility\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Auth\RegisterFacilityRequest;
use App\Models\Facility;
use App\Models\FacilityUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

class RegisteredFacilityController extends Controller
{
    public function create(): View
    {
        return view('facility.auth.register');
    }

    public function store(RegisterFacilityRequest $request): RedirectResponse
    {
        $data = $request->safe()->only(['facility_name', 'email', 'phone', 'password']);

        $facilityUser = DB::transaction(function () use ($data): FacilityUser {
            $facility = Facility::query()->create([
                'name' => $data['facility_name'],
                'type' => 'medical_center',
                'city' => null,
                'phone' => $data['phone'],
                'email' => $data['email'],
                'bookings_enabled' => false,
                'is_active' => true,
                'verification_status' => 'profile_incomplete',
            ]);

            return $facility->users()->create([
                'name' => $data['facility_name'],
                'email' => $data['email'],
                'phone' => $data['phone'],
                'password' => $data['password'],
                'role' => 'owner',
                'status' => 'active',
                'terms_accepted_at' => now(),
            ]);
        });

        Auth::guard('facility')->login($facilityUser);
        $request->session()->regenerate();

        return redirect()->route('facility.onboarding.profile.edit');
    }
}
