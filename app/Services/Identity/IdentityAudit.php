<?php

namespace App\Services\Identity;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

/**
 * What happens to central accounts and their access, in the central audit
 * log (Sistema → Auditoría): who registered a number, who was given which
 * Financiero user and how, and every entry of the support account.
 */
class IdentityAudit
{
    private const LOG = 'identity';

    /**
     * @param  Model  $subject  the account or the entity it is about
     * @param  string  $label  what the log shows; never a whole ID number
     * @param  array<string, mixed>  $details
     */
    public static function record(string $event, Model $subject, string $label, array $details = [], ?Model $causer = null): void
    {
        $client = app()->runningInConsole() && ! app()->runningUnitTests() ? [] : [
            'ip' => request()->ip(),
            'user_agent' => Str::limit((string) request()->userAgent(), 500, ''),
        ];

        $activity = activity(self::LOG)
            ->event($event)
            ->performedOn($subject)
            ->withProperties(['label' => $label, ...$details, ...$client]);

        ($causer === null ? $activity->causedByAnonymous() : $activity->causedBy($causer))->log($event);
    }
}
