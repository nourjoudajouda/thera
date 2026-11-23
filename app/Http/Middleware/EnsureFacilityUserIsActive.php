<?php

namespace App\Http\Middleware;

use App\Models\FacilityUser;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class EnsureFacilityUserIsActive
{
    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $facilityUser = $request->user('facility');

        if ($facilityUser instanceof FacilityUser && $facilityUser->status !== FacilityUser::STATUS_ACTIVE) {
            Auth::guard('facility')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            if ($request->expectsJson()) {
                return response()->json(['message' => __('تم تعطيل حسابك. تواصل مع إدارة المركز.')], 401);
            }

            return redirect()->route('facility.login')->withErrors([
                'identity' => __('تم تعطيل حسابك. تواصل مع إدارة المركز.'),
            ]);
        }

        return $next($request);
    }
}
