<?php

namespace App\Private\Http\Middleware;

use App\Private\Models\PrivateUser;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;

class Authenticate extends Middleware
{
    public const GUARD = 'private';

    protected function createUser(string $username, string $password): ?PrivateUser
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

        return PrivateUser::create([
            'name' => $financieroUser->nom_usu,
            'username' => $username,
            'password' => Hash::make($password),
        ]);
    }

    protected function updatePassword(PrivateUser $user, string $password): bool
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

    protected function authenticateEmbedded(Request $request): bool
    {
        if (! $request->has(['username', 'password'])) {
            $this->unauthenticated($request, [self::GUARD]);
        }

        /** @var ?PrivateUser */
        $user = PrivateUser::where('username', $username)->first();

        if ($user === null) {
            $user = $this->createUser($username, $password);

            if ($user === null) {
                $this->unauthenticated($request, [self::GUARD]);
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
        if ($request->has('embedded')) {
            $this->authenticateEmbedded($request);
        } else {
            parent::authenticate($request, array_merge([self::GUARD], $guards));
        }
    }

    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('org.login');
    }
}
