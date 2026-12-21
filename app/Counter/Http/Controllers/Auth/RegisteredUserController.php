<?php

namespace App\Counter\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Counter\Models\CounterUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;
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
            'username' => 'nullable|string|max:255',
            'name' => 'required|string|max:255',
            'email' => 'required|string|email|max:255|unique:counter_users,email',
            'phone_number' => 'nullable|string|max:50',
            'address' => 'nullable|string|max:255',
            'identification_type' => 'nullable|string|max:20',
            'identification_number' => 'nullable|string|max:20',
            'password' => ['required', 'string', 'confirmed', Password::min(8)],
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
