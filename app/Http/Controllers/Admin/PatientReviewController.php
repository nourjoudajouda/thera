<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\FacilityReview;
use App\Models\PatientReview;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class PatientReviewController extends Controller
{
    public function index(Request $request): View
    {
        abort_unless($request->user('admin')->is_active, 403);

        $facilityReviews = $request->query('target') === 'facility';
        $query = $facilityReviews ? FacilityReview::with('facility') : PatientReview::with('doctor');

        return view('admin.patient-reviews', [
            'facilityReviews' => $facilityReviews,
            'records' => $query->orderByDesc('id')->paginate(20)->withQueryString(),
        ]);
    }

    public function update(Request $request, PatientReview $review): RedirectResponse
    {
        return $this->moderate($request, $review, 'review_moderated');
    }

    public function updateFacility(Request $request, FacilityReview $review): RedirectResponse
    {
        return $this->moderate($request, $review, 'facility_review_moderated');
    }

    private function moderate(Request $request, PatientReview|FacilityReview $review, string $event): RedirectResponse
    {
        abort_unless($request->user('admin')->is_active, 403);
        $data = $request->validate(['status' => ['required', 'in:approved,rejected'], 'reason' => ['required', 'string', 'max:500']]);
        $review->update(['status' => $data['status'], 'review_reason' => $data['reason'], 'reviewed_by' => $request->user('admin')->id]);
        $review->patient->recordAccess($event, adminId: $request->user('admin')->id, detail: ['review_id' => $review->id, 'status' => $review->status]);

        return back()->with('status', 'تم حفظ مراجعة التقييم.');
    }
}
