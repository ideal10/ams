<?php

namespace App\Organization\Http\Middleware;

use App\Organization\Models\OrganizationUser;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class Authenticate extends Middleware
{

    protected function createUser(string $username, string $password): ?OrganizationUser
    {
        try {
            $DB = tenant()->legacyDatabase();
            $financieroUser = $DB->table('usuarios')
                ->select(['nom_usu', 'pass_usu'])
                ->where('usu_usu', $username)
                ->where('pass_usu', $password)
                ->first();
        } catch (\Throwable) {
            return null;
        }  finally {
            tenant()->legacyDatabaseClose();
        }

        if ($financieroUser === null) {
            return null;
        }

        return OrganizationUser::create([
            'name' => $financieroUser->nom_usu,
            'username' => $username,
            'password' => Hash::make($password),
        ]);
    }

    protected function updatePassword(OrganizationUser $user, string $password): bool
    {
        try {
            $DB = tenant()->legacyDatabase();
            $financieroUser = $DB->table('usuarios')
                ->select(['nom_usu', 'pass_usu'])
                ->where('usu_usu', $user->username)
                ->where('pass_usu', $password)
                ->first();
        } catch (\Throwable $e) {
            return false;
        } finally {
            tenant()->legacyDatabaseClose();
        }

        if ($financieroUser === null) {
            return false;
        }

        $user->update(['password' => Hash::make($password)]);

        return true;
    }

    protected function authenticateEmbedded(Request $request, string $username, string $password): bool
    {
        /** @var ?OrganizationUser */
        $user = OrganizationUser::where('username', $username)->first();

        if ($user === null) {
            $user = $this->createUser($username, $password);

            if ($user === null) {
                $request->session()->flash('error', 'Error al iniciar sesión: Usuario no encontrado');
                return false;
            }
        }

        if (! Hash::check($password, $user->password)) {
            if (! $this->updatePassword($user, $password)) {
                $request->session()->flash('error', 'Error al iniciar sesión: Contraseña incorrecta');
                return false;
            }
        }

        $user->update(['last_login_at' => now()]);
        Auth::login($user);
        $request->session()->regenerate();

        return true;
    }

    /**
     * @param Request $request
     */
    protected function authenticate($request, array $guards)
    {
        if ($request->has(['embedded', 'username', 'password'])) {
            if ($this->authenticateEmbedded($request, $request->input('username'), $request->input('password'))) {
                return;
            }
        }

        parent::authenticate($request, array_merge($guards, ['organization']));
    }

    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('org.login');
    }
}
