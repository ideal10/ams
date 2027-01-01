<?php

namespace App\Console\Commands;

use App\Models\IdentityAccount;
use App\Services\Identity\IdentityAudit;
use App\Services\Identity\IssuerSettings;
use App\Services\Identity\TokenIssuer;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * The one account Ideal 10 support shares, which enters every entity's
 * Financiero as user 1. Only whoever has the console gives it, takes it away
 * or sets its password: the issuer's own pages never mail it a link.
 */
class ManageIdentitySupport extends Command
{
    protected $signature = 'identity:support
        {email : Email of the support account}
        {--grant : Make it the support account, creating it if needed; its password is then set with --send-link}
        {--send-link : Mail the link to choose its password, which also closes its open sessions}
        {--revoke : Take its access away and disable it}';

    protected $description = 'Grant, revoke or mail the password link of the shared support account';

    public function handle(TokenIssuer $tokens): int
    {
        $email = Str::lower(trim((string) $this->argument('email')));
        $actions = array_keys(array_filter($this->options(), fn (mixed $value, string $name): bool => $value === true
            && in_array($name, ['grant', 'send-link', 'revoke'], true), ARRAY_FILTER_USE_BOTH));

        if (count($actions) !== 1) {
            return $this->refuse('Give exactly one of --grant, --send-link or --revoke.');
        }

        if (filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
            return $this->refuse("[{$email}] is not an email.");
        }

        $account = IdentityAccount::query()->where('email', $email)->first();

        if ($actions[0] !== 'grant' && ! $account?->is_support) {
            return $this->refuse("[{$email}] is not the support account.");
        }

        return match ($actions[0]) {
            'grant' => $this->grant($account, $email),
            'send-link' => $this->sendLink($account),
            'revoke' => $this->revoke($account, $tokens),
        };
    }

    private function grant(?IdentityAccount $account, string $email): int
    {
        $current = IdentityAccount::query()->where('is_support', true)->first();

        if ($current !== null && $current->email === $email) {
            $this->info("[{$email}] is already the support account.");

            return self::SUCCESS;
        }

        if ($current !== null) {
            return $this->refuse("There is one support account and it is [{$current->email}]: revoke it first.");
        }

        if ($account?->financieroUsers()->exists()) {
            return $this->refuse("[{$email}] is linked to users of an entity: use another email.");
        }

        $account ??= new IdentityAccount(['name' => 'Soporte Ideal 10', 'email' => $email]);
        // Whatever password it had was a person's, and may be a short one.
        $account->forceFill([
            'email_verified_at' => $account->email_verified_at ?? now(),
            'password' => null,
            'password_changed_at' => now(),
            'remember_token' => null,
            'is_active' => true,
            'is_support' => true,
        ])->save();
        // A link mailed before, to whoever had the account, would choose the password.
        Password::broker('identity_accounts')->deleteToken($account);
        IdentityAudit::record('support_granted', $account, $email);
        $this->info("[{$email}] is the support account. Set its password with --send-link.");

        return self::SUCCESS;
    }

    private function sendLink(IdentityAccount $account): int
    {
        if (! IssuerSettings::enabled()) {
            return $this->refuse('The issuer is off (IDENTITY_ISSUER_ENABLED): the link would not open.');
        }

        $status = Password::broker('identity_accounts')->sendResetLink(['email' => $account->email]);

        if ($status !== Password::RESET_LINK_SENT) {
            return $this->refuse('The link was not sent: '.__($status));
        }

        IdentityAudit::record('support_link_sent', $account, $account->email);
        $this->info("Link sent to [{$account->email}].");

        return self::SUCCESS;
    }

    private function revoke(IdentityAccount $account, TokenIssuer $tokens): int
    {
        $account->forceFill(['is_support' => false, 'is_active' => false])->save();
        $tokens->revokeFor($account);
        IdentityAudit::record('support_revoked', $account, $account->email);
        $this->info("[{$account->email}] no longer enters. A Financiero session already open lasts until it expires.");

        return self::SUCCESS;
    }

    private function refuse(string $reason): int
    {
        $this->error($reason);

        return self::FAILURE;
    }
}
