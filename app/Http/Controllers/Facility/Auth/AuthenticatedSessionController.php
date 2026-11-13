<?php

namespace App\Http\Controllers\Facility\Auth;

use App\Http\Controllers\Controller;
use App\Http\Requests\Facility\Auth\LoginRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthenticatedSessionController extends Controller
{
    public function create(): View
    {
        return view('facility.auth.login');
    }

    public function store(LoginRequest $request): RedirectResponse
    {
        $request->authenticate();
        $request->session()->regenerate();

        return redirect()->intended(route('facility.dashboard', absolute: false));
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('facility')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('facility.login');
    }
}
