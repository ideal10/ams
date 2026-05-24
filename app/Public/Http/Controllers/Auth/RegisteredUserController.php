<?php

namespace App\Public\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Public\Models\PublicUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Show the registration page.
     */
    public function create(): Response
    {
        return Inertia::render('auth/Register');
    }

    /**
     * Create a new registered user.
     */
    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'username' => 'nullable|string',
            'name' => 'required|string',
            'email' => 'required|string',
            'phone_number' => 'nullable|string',
            'address' => 'nullable|string',
            'password' => 'required|string|confirmed'
        ]);

        PublicUser::create([
            'username' => $validated['username'],
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone_number' => $validated['phone_number'],
            'address' => $validated['address'],
            'password' => Hash::make($validated['password']),
        ]);

        return to_route('public.login');
    }
}
