<?php

namespace App\Counter\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Counter\Models\CounterUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
            'email' => 'required|string|email|unique:counter_users,email',
            'phone_number' => 'nullable|string',
            'address' => 'nullable|string',
            'identification_type' => 'nullable|string',
            'identification_number' => 'nullable|string',
            'password' => 'required|string|confirmed',
        ]);

        CounterUser::create([
            'username' => $validated['username'] ?? null,
            'name' => $validated['name'],
            'email' => $validated['email'],
            'phone_number' => $validated['phone_number'] ?? null,
            'address' => $validated['address'] ?? null,
            'identification_type' => $validated['identification_type'] ?? null,
            'identification_number' => $validated['identification_number'] ?? null,
            'password' => Hash::make($validated['password']),
        ]);

        return to_route('counter.login');
    }
}
