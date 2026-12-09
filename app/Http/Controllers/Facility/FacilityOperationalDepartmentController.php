<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\StoreOperationalDepartmentRequest;
use App\Http\Requests\Facility\UpdateOperationalDepartmentRequest;
use App\Models\OperationalDepartment;
use App\Models\OperationalDepartmentInvitation;
use App\Models\OperationalDepartmentUser;
use App\Notifications\OperationalDepartmentInvitationNotification;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class FacilityOperationalDepartmentController extends Controller
{
    public function index(Request $request): View
    {
        $facilityUser = $request->user('facility');
        abort_unless($facilityUser->canManageFacilityUsers(), 403);

        return view('facility.operational-departments.index', [
            'facilityUser' => $facilityUser,
            'facility' => $facilityUser->facility,
            'departments' => $facilityUser->facility->operationalDepartments()->with(['invitation', 'manager'])->get()->keyBy('type'),
            'types' => OperationalDepartment::TYPES,
        ]);
    }

    public function store(StoreOperationalDepartmentRequest $request): JsonResponse|RedirectResponse
    {
        $token = Str::random(64);
        $data = $request->validated();
        $invitation = DB::transaction(function () use ($request, $data, $token): OperationalDepartmentInvitation {
            $department = $request->user('facility')->facility->operationalDepartments()->create([
                'created_by_id' => $request->user('facility')->id,
                'type' => $data['type'], 'name' => $data['name'], 'phone' => $data['phone'], 'email' => $data['email'],
                'address' => $data['address'] ?? null, 'accepts_internal_orders' => $data['accepts_internal_orders'],
            ]);

            return $department->invitation()->create([
                'invited_by_id' => $request->user('facility')->id,
                'name' => $data['manager_name'], 'email' => $data['manager_email'],
                'token_hash' => hash('sha256', $token), 'expires_at' => now()->addHours(72),
            ]);
        });
        Notification::route('mail', $invitation->email)->notify(new OperationalDepartmentInvitationNotification($invitation, $token));

        return $this->respond($request, __('تم إنشاء القسم وإرسال دعوة التفعيل إلى مديره.'));
    }

    public function update(UpdateOperationalDepartmentRequest $request, OperationalDepartment $operationalDepartment): JsonResponse|RedirectResponse
    {
        $operationalDepartment->update($request->validated());

        return $this->respond($request, __('تم تحديث خصائص القسم بنجاح.'));
    }

    public function showInvitation(Request $request, OperationalDepartmentInvitation $invitation): View
    {
        $this->ensureValidInvitation($invitation, $request->query('token'));

        return view('operational-departments.accept-invitation', ['invitation' => $invitation->load('department.facility'), 'token' => $request->query('token')]);
    }

    public function acceptInvitation(Request $request, OperationalDepartmentInvitation $invitation): RedirectResponse
    {
        $this->ensureValidInvitation($invitation, $request->input('token'));
        $data = $request->validate(['token' => ['required', 'string'], 'password' => ['required', 'confirmed', Password::min(10)->letters()->mixedCase()->numbers()]]);
        DB::transaction(function () use ($invitation, $data): void {
            OperationalDepartmentUser::create(['operational_department_id' => $invitation->operational_department_id, 'name' => $invitation->name, 'email' => $invitation->email, 'password' => $data['password'], 'email_verified_at' => now()]);
            $invitation->update(['status' => 'accepted', 'accepted_at' => now()]);
        });

        if (in_array($invitation->department->type, ['laboratory', 'radiology'], true)) {
            return redirect()->route('department.login')->with('status', __('تم تفعيل حساب مدير القسم. سجّل الدخول لإدارة الفحوصات والطلبات.'));
        }

        return redirect()->route('facility.login')->with('status', __('تم تفعيل حساب مدير القسم. ستتوفر بوابة القسم المستقلة في المرحلة التالية.'));
    }

    private function ensureValidInvitation(OperationalDepartmentInvitation $invitation, mixed $token): void
    {
        if (! is_string($token) || $invitation->status !== 'pending' || $invitation->expires_at->isPast() || ! hash_equals($invitation->token_hash, hash('sha256', $token))) {
            throw ValidationException::withMessages(['invitation' => __('رابط الدعوة غير صالح أو انتهت صلاحيته.')]);
        }
    }

    private function respond(Request $request, string $message): JsonResponse|RedirectResponse
    {
        $url = route('facility.operational-departments.index');

        return $request->expectsJson()
            ? response()->json(['message' => $message, 'refresh' => true, 'url' => $url])
            : redirect()->to($url)->with('status', $message);
    }
}
