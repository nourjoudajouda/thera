<?php

namespace App\Http\Controllers\Facility\Onboarding;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Onboarding\UpdateFacilityProfileRequest;
use App\Services\Facility\FacilityAuditRecorder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Throwable;

class FacilityProfileController extends Controller
{
    public function edit(Request $request): View
    {
        $facilityUser = $request->user('facility');

        return view('facility.onboarding.profile', [
            'facilityUser' => $facilityUser,
            'facility' => $facilityUser->facility,
        ]);
    }

    public function update(UpdateFacilityProfileRequest $request, FacilityAuditRecorder $auditRecorder): JsonResponse|RedirectResponse
    {
        $facility = $request->user('facility')->facility;
        $profileData = $request->safe()->only([
            'name', 'type', 'phone', 'email', 'city', 'area', 'address', 'latitude', 'longitude',
            'location_url', 'responsible_name', 'responsible_job_title', 'administrative_phone', 'administrative_email',
        ]);
        $newLogoPath = $request->file('logo')?->store('facility-logos/'.$facility->id, 'public');
        $oldLogoPath = $facility->logo_path;

        if (is_string($newLogoPath)) {
            $profileData['logo_path'] = $newLogoPath;
        }

        $before = $facility->only(array_keys($profileData));

        try {
            if ($request->input('intent') === 'draft') {
                $facility->update($profileData);
                $this->recordProfileChange($request, $auditRecorder, $before);

                if ($newLogoPath && $oldLogoPath) {
                    Storage::disk('public')->delete($oldLogoPath);
                }

                if ($request->expectsJson()) {
                    return response()->json([
                        'message' => __('تم حفظ مسودة بيانات المركز.'),
                    ]);
                }

                return redirect()->route('facility.onboarding.profile.edit')
                    ->with('status', __('تم حفظ مسودة بيانات المركز.'));
            }

            $facility->update([
                ...$profileData,
                'profile_completed_at' => now(),
                'verification_status' => $facility->verification_status === 'profile_incomplete'
                    ? 'services_required'
                    : $facility->verification_status,
            ]);
            $this->recordProfileChange($request, $auditRecorder, $before);

            if ($newLogoPath && $oldLogoPath) {
                Storage::disk('public')->delete($oldLogoPath);
            }

            $servicesUrl = route('facility.onboarding.services.edit');

            if ($request->expectsJson()) {
                return response()->json([
                    'message' => __('تم حفظ البيانات الأساسية. الخطوة التالية: التخصصات والخدمات.'),
                    'navigate' => true,
                    'url' => $servicesUrl,
                ]);
            }

            return redirect()->to($servicesUrl)
                ->with('status', __('تم حفظ البيانات الأساسية. الخطوة التالية: التخصصات والخدمات.'));
        } catch (Throwable $exception) {
            if ($newLogoPath) {
                Storage::disk('public')->delete($newLogoPath);
            }

            throw $exception;
        }
    }

    /** @param array<string, mixed> $before */
    private function recordProfileChange(UpdateFacilityProfileRequest $request, FacilityAuditRecorder $auditRecorder, array $before): void
    {
        $facility = $request->user('facility')->facility->refresh();
        $after = $facility->only(array_keys($before));

        if ($before === $after) {
            return;
        }

        $auditRecorder->record(
            $facility->id,
            $request->user('facility'),
            'facility_profile_updated',
            'facility',
            $facility->id,
            $facility->name,
            $before,
            $after,
        );
    }
}
