<?php

namespace App\Private\Http\Middleware;

use App\Private\Models\PrivateUser;
use Illuminate\Auth\Middleware\Authenticate as Middleware;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Http\Request;

// TODO: This needs a reimplementation

class Authenticate extends Middleware
{
    public const GUARD = 'private';

    protected function createUser(string $username, string $password)
    {
        /*
        try {
            $DB = tenant()->legacyDatabase();
            $financieroUser = FinancieroUser::findForCredentials($DB, $username, $password);
        } catch (\Throwable) {
            return null;
        } finally {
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
        */
    }

    protected function updatePassword(PrivateUser $user, string $password)
    {
        /*
        try {
            $DB = tenant()->legacyDatabase();
            $financieroUser = FinancieroUser::findForCredentials($DB, $user->username, $password);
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
        */
    }

    /**
     * @param Request $request
     */
    protected function authenticateEmbedded($request, array $guards): bool
    {
        if (! $request->has(['username', 'password'])) {
            $this->unauthenticated($request, $guards);
        }

        $username = $request->string('username')->trim()->toString();
        $password = $request->string('password')->toString();

        /** @var ?PrivateUser */
        $user = PrivateUser::where('username', $username)->first();

        if ($user === null) {
            $user = $this->createUser($username, $password);

            if ($user === null) {
                $this->unauthenticated($request, $guards);
            }
        }

        if (! (Hash::check($password, $user->password) || $this->updatePassword($user, $password))) {
            $request->session()->flash('error', 'Error al iniciar sesión: Contraseña incorrecta');

            return false;
        }

        $user->update(['last_login_at' => now()]);
        Auth::guard(static::GUARD)->login($user);
        $request->session()->regenerate();

        return true;
    }

    /**
     * @param Request $request
     */
    protected function authenticate($request, array $guards)
    {
        //if ($request->has('embedded')) {
        //    $this->authenticateEmbedded($request, [static::GUARD, ...$guards]);
        //} else {
            parent::authenticate($request, [static::GUARD, ...$guards]);
        //}
    }

    protected function redirectTo(Request $request): ?string
    {
        return $request->expectsJson() ? null : route('private.login');
    }
}
