<?php

namespace App\Http\Controllers\Identity;

use App\Http\Controllers\Controller;
use App\Models\IdentityAccount;
use App\Services\Identity\ClientNetwork;
use App\Services\Identity\DocumentNumber;
use App\Services\Identity\IdentityAudit;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Support\Timebox;
use Illuminate\Validation\ValidationException;

/**
 * The page the mailed link opens: choose the central password, then continue
 * signed in. Opening the link proves the email, so an unverified account
 * becomes verified.
 *
 * An account without an ID number also gives its name and number, once: the
 * number finds the person's entities, so only support can change it later.
 */
class NewPasswordController extends Controller
{
    private const BROKER = 'identity_accounts';

    /** New ID numbers a day for one mailbox. */
    private const NUMBERS_PER_MAILBOX = 2;

    private const DAY = 86400;

    /** What checking a link takes at least: more than comparing its token, which only happens for an email that was sent one. */
    private const LINK_CHECK_MICROSECONDS = 300_000;

    public function create(Request $request, string $token): View
    {
        $email = mb_strtolower(trim((string) $request->query('email')));
        $account = $this->accountWithLink($email, $token);

        return view('identity.password.reset', [
            'token' => $token,
            'email' => $email,
            'valid' => $account !== null,
            'name' => $account?->name,
            'asksForNumber' => $account !== null && $this->asksForNumber($account),
            'minimum' => $account?->minimumPasswordLength(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email', 'max:255'],
        ]);

        $email = mb_strtolower(trim((string) $request->input('email')));
        // Before the other fields: what they must hold says something about the account.
        $account = $this->accountWithLink($email, (string) $request->input('token'))
            ?? throw $this->invalidLink();

        $request->validate([
            'password' => ['required', 'string', 'min:'.$account->minimumPasswordLength(), 'max:255', 'confirmed'],
        ]);

        $details = $this->asksForNumber($account) ? $this->personDetails($request, $account) : [];

        $status = Password::broker(self::BROKER)->reset(
            ['email' => $email, ...$request->only('password', 'password_confirmation', 'token')],
            function (IdentityAccount $resetAccount, string $password) use (&$account, $details): void {
                $resetAccount->forceFill([
                    ...$details,
                    'password' => $password,
                    'password_changed_at' => now(),
                    'email_verified_at' => $resetAccount->email_verified_at ?? now(),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($resetAccount));
                $account = $resetAccount;
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw $this->invalidLink();
        }

        if ($details !== []) {
            IdentityAudit::record('number_registered', $account, $account->email.' · '.DocumentNumber::lastDigits($account->document_number), causer: $account);
        }

        // Not to the request that sent them to sign in: the application forgets
        // it after some minutes, and a mail can take longer. "Sus entidades" offers it.
        $request->session()->put(EntityAccessController::SESSION_CAME_FROM, SessionController::intendedClient($request)?->getKey());
        $request->session()->forget('url.intended');
        Auth::guard('identity')->login($account);
        SessionController::signIn($request, $account);

        return to_route('identity.home');
    }

    private function accountWithLink(string $email, string $token): ?IdentityAccount
    {
        return app(Timebox::class)->call(function (Timebox $timebox) use ($email, $token): ?IdentityAccount {
            $account = $email === '' ? null : IdentityAccount::query()->where('email', $email)->where('is_active', true)->first();

            if ($account === null || ! Password::broker(self::BROKER)->tokenExists($account, $token)) {
                return null;
            }

            $timebox->returnEarly();

            return $account;
        }, self::LINK_CHECK_MICROSECONDS);
    }

    private function asksForNumber(IdentityAccount $account): bool
    {
        return $account->document_number === null && ! $account->is_support;
    }

    private function invalidLink(): ValidationException
    {
        return ValidationException::withMessages(['password' => __('El enlace ya no es válido. Pida uno nuevo.')]);
    }

    /**
     * @return array{name: string, document_number: string}
     */
    private function personDetails(Request $request, IdentityAccount $account): array
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'document_number' => ['required', 'string', 'max:20'],
        ]);

        $number = DocumentNumber::normalize($validated['document_number'])
            ?? throw ValidationException::withMessages(['document_number' => __('Escriba su número de identificación completo.')]);

        $this->limitNewNumbers($request, $account);

        return ['name' => trim($validated['name']), 'document_number' => $number];
    }

    /**
     * Each number shows where a person works, so looking up many has to cost
     * many mailboxes and many networks.
     */
    private function limitNewNumbers(Request $request, IdentityAccount $account): void
    {
        $mailbox = preg_replace('/\+[^@]*(?=@)/', '', mb_strtolower($account->email));

        $limits = [
            'identity-number-mailbox:'.$mailbox => self::NUMBERS_PER_MAILBOX,
            'identity-number-ip:'.ClientNetwork::of($request) => (int) config('identity.numbers_per_ip_per_day'),
        ];

        foreach ($limits as $key => $limit) {
            if (RateLimiter::hit($key, self::DAY) > $limit) {
                throw ValidationException::withMessages(['document_number' => __('Hoy se registraron demasiados números desde aquí. Inténtelo mañana o llame a soporte.')]);
            }
        }
    }
}
