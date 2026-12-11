<?php

namespace App\Http\Controllers;

use App\Http\Requests\ProfileUpdateRequest;
use App\Models\AdminUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * The signed-in Admin user's profile: their details, language and password.
     */
    public function edit(Request $request): Response
    {
        /** @var AdminUser $user */
        $user = $request->user('admin');

        return Inertia::render('profile/Edit', [
            'user' => $user->only('name', 'username', 'email', 'locale'),
            'canChangeUsername' => $user->canChangeOwnUsername(),
            'locales' => config('app.admin_locales'),
        ]);
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->user('admin')->update($request->validated());

        // The form says "Guardado." by itself.
        return to_route('admin.profile.edit');
    }
}
