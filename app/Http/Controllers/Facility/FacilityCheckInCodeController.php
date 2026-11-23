<?php

namespace App\Http\Controllers\Facility;

use App\Http\Controllers\Controller;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

class FacilityCheckInCodeController extends Controller
{
    public function __invoke(Request $request): Response
    {
        $facilityUser = $request->user('facility');
        $facility = $facilityUser->facility;
        $svg = (new Writer(new ImageRenderer(
            new RendererStyle(520),
            new SvgImageBackEnd,
        )))->writeString($facility->checkInCode());

        return response()
            ->view('facility.check-in-code', compact('facilityUser', 'facility', 'svg'))
            ->header('Cache-Control', 'private, no-store');
    }
}
