<?php

namespace App\Admin\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class AuthenticatedSessionController extends Controller
{
    /**
     * Show the login page.
     */
    public function create(): Response
    {
        return Inertia::render('auth/Login');
    }

    /**
     * Handle an incoming authentication request.
     */
    public function store(Request $request): RedirectResponse
    {
        //$request->authenticate();

        $validated = $request->validate([
            'username' => 'required|string',
            'password' => 'required|string',
            'remember' => 'nullable|boolean'
        ]);

        if (! Auth::guard('admin')->attempt([
            'username' => $validated['username'],
            'password' => $validated['password']
        ], $validated['remember'])) {
            return back()->with([
                'error' => 'admin.credentials',
                'raw_error' => 'The provided credentials do not match our records.'
            ]);
        }

        $request->session()->regenerate();

        return to_route('admin.dashboard');
    }

    /**
     * Destroy an authenticated session.
     */
    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('admin')->logout();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return to_route('admin.welcome')->with('success', 'Logged out');
    }
}
