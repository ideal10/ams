<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use Closure;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules\Password;

class PasswordController extends Controller
{
    /**
     * Change the user's password (Profile).
     */
    public function update(Request $request): RedirectResponse
    {
        $validated = $request->validateWithBag('updatePassword', [
            'current_password' => ['required', 'current_password:admin'],
            'password' => ['required', Password::defaults(), 'confirmed'],
        ]);

        $request->user('admin')->update([
            'password' => $validated['password'],
            'must_change_password' => false,
        ]);

        // The form says "Guardado." by itself.
        return back();
    }

    /**
     * Replace the temporary password an admin gave this account, on its
     * first sign-in. Having just signed in with it is the proof of identity,
     * so the current password isn't asked again; the new one must differ.
     */
    public function replaceTemporary(Request $request): RedirectResponse
    {
        /** @var AdminUser $user */
        $user = $request->user('admin');
        abort_unless($user->must_change_password, 403);

        $validated = $request->validateWithBag('temporaryPassword', [
            'password' => [
                'required', Password::defaults(), 'confirmed',
                function (string $attribute, mixed $value, Closure $fail) use ($user): void {
                    if (Hash::check((string) $value, $user->password)) {
                        $fail(__('La nueva contraseña debe ser distinta de la temporal.'));
                    }
                },
            ],
        ]);

        $user->update([
            'password' => $validated['password'],
            'must_change_password' => false,
        ]);

        return back()->with('admin.status', __('¡Listo! Tu contraseña quedó guardada.'));
    }
}
