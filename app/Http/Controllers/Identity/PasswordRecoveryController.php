<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\IdentityAccount;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;

use function Illuminate\Support\defer;

/**
 * "¿Olvidó su contraseña?" and "Cree su cuenta" on the issuer: the mail with
 * a link to create or change the central password (the `identity_accounts`
 * broker). Registering is the same step for an email without an account.
 *
 * Any email gets the same "revise su correo" page in the same time, so
 * nobody can tell which ones have an account: everything that depends on the
 * account, hashing its token included, happens after the answer.
 */
class PasswordRecoveryController extends Controller
{
    private const BROKER = 'identity_accounts';

    public function create(): View
    {
        return view('identity.password.forgot');
    }

    public function store(Request $request): RedirectResponse
    {
        $email = $this->email($request);

        defer(fn () => $this->sendLink($this->account($email)));

        return to_route('identity.password.sent');
    }

    public function createAccount(): View
    {
        return view('identity.register');
    }

    /**
     * The account has no name, number or password until its link is used, and
     * can do nothing before that.
     */
    public function storeAccount(Request $request): RedirectResponse
    {
        $email = $this->email($request);

        defer(fn () => $this->sendLink(IdentityAccount::query()->createOrFirst(['email' => $email], ['name' => ''])));

        return to_route('identity.password.sent');
    }

    /**
     * "Revise su correo": the same page whether or not a link was sent.
     */
    public function sentPage(): View
    {
        return view('identity.password.sent', [
            'expiresInMinutes' => (int) config('auth.passwords.'.self::BROKER.'.expire'),
        ]);
    }

    /**
     * Only plain letters: the database takes "ańa@" and "ana@" as one address,
     * so whoever wrote it first would keep the other person from registering.
     */
    private function email(Request $request): string
    {
        return mb_strtolower(trim($request->validate([
            'email' => ['required', 'string', 'email', 'max:255', 'ascii'],
        ], [
            'email.ascii' => __('Escriba su correo sin tildes, eñes ni otros signos especiales.'),
        ])['email']));
    }

    private function account(string $email): ?IdentityAccount
    {
        return IdentityAccount::query()->where('email', $email)->first();
    }

    /**
     * The broker's own throttle (one link a minute per account) is not
     * reported: the person sees the same page either way.
     */
    private function sendLink(?IdentityAccount $account): void
    {
        if ($account?->is_active && ! $account->is_support) {
            Password::broker(self::BROKER)->sendResetLink(['email' => $account->email]);
        }
    }
}
