<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\AdminUser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

class PasswordResetLinkController extends Controller
{
    /**
     * Show the "forgot password" page.
     */
    public function create(Request $request): Response
    {
        return Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('admin.status'),
        ]);
    }

    /**
     * Send the reset link. The account is identified by its username; the
     * link goes to the email on file, and an account without one is told to
     * ask an administrator.
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'username' => ['required', 'string', 'max:50'],
        ]);

        $username = mb_strtolower(trim((string) $request->input('username')));
        $user = AdminUser::query()->where('username', $username)->first();

        if ($user === null) {
            return $this->failed($request, __('No encontramos ningún usuario con ese nombre.'));
        }

        if (blank($user->email)) {
            return $this->failed($request, __('Este usuario no tiene un correo registrado. Pide a un administrador que restablezca tu contraseña.'));
        }

        $status = Password::broker('admin_users')->sendResetLink(['username' => $username]);

        return $status === Password::RESET_LINK_SENT
            ? back()->with('admin.status', __('Te enviamos al correo de tu cuenta el enlace para restablecer tu contraseña.'))
            : $this->failed($request, __($status));
    }

    private function failed(Request $request, string $message): RedirectResponse
    {
        return back()->withInput($request->only('username'))
            ->withErrors(['username' => $message]);
    }
}
