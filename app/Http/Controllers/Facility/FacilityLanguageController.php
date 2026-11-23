<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\ChangeFacilityLanguageRequest;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\App;

class FacilityLanguageController extends Controller
{
    /**
     * Handle the incoming request.
     */
    public function __invoke(ChangeFacilityLanguageRequest $request): JsonResponse
    {
        $locale = $request->validated('locale');
        $request->session()->put('facility_locale', $locale);
        App::setLocale($locale);

        return response()->json([
            'message' => __('facility.language.changed'),
            'locale' => $locale,
            'direction' => $locale === 'ar' ? 'rtl' : 'ltr',
            'refresh' => true,
        ]);
    }
}
