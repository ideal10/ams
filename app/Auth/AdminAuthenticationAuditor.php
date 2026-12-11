<?php

namespace App\Auth;

use App\Models\AdminUser;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Support\Str;

/**
 * Admin sign-ins, sign-outs and failed attempts go to the central audit log
 * (`activity_log`, log "access") next to the content changes. A failed
 * attempt keeps the username or email that was typed (`label`), so repeated
 * guesses against one account are visible. Each entry keeps the IP address
 * and browser (shown in Sistema → Auditoría). Office and Counter sign-ins
 * are not logged here.
 */
class AdminAuthenticationAuditor
{
    private const GUARD = 'admin';

    private const LOG = 'access';

    public function login(Login $event): void
    {
        if ($event->guard === self::GUARD && $event->user instanceof AdminUser) {
            $this->record('login', $event->user);
        }
    }

    public function logout(Logout $event): void
    {
        if ($event->guard === self::GUARD && $event->user instanceof AdminUser) {
            $this->record('logout', $event->user);
        }
    }

    public function failed(Failed $event): void
    {
        if ($event->guard !== self::GUARD) {
            return;
        }

        $user = $event->user instanceof AdminUser ? $event->user : null;
        $label = (string) ($event->credentials['username'] ?? $event->credentials['email'] ?? '');

        activity(self::LOG)
            ->event('login_failed')
            ->when($user !== null, fn ($logger) => $logger->performedOn($user))
            ->withProperties(['label' => $label, ...$this->client()])
            ->log('login_failed');
    }

    private function record(string $event, AdminUser $user): void
    {
        activity(self::LOG)
            ->event($event)
            ->performedOn($user)
            ->causedBy($user)
            ->withProperties($this->client())
            ->log($event);
    }

    /**
     * @return array{ip: string|null, user_agent: string}
     */
    private function client(): array
    {
        return [
            'ip' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 500, ''),
        ];
    }
}
