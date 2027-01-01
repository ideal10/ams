<?php

namespace App\Services\Identity;

use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use Illuminate\Database\UniqueConstraintViolationException;

/**
 * Which Financiero user each account is. This is the only place where a link
 * is made or undone: Financiero stores nothing and checks the token on every
 * sign-in. Each change is in the audit log of the entity.
 *
 * @phpstan-import-type FinancieroUser from FinancieroUserApi
 */
class FinancieroUserLinks
{
    /**
     * Gives the user to the account. The caller has just read the user from
     * Financiero and has the proof it is theirs: its password, or an
     * operator's approval.
     *
     * @param  FinancieroUser  $user
     */
    public function link(IdentityAccount $account, Entity $entity, array $user, string $by, ?AdminUser $operator = null): LinkOutcome
    {
        try {
            return $account->getConnection()->transaction(fn (): LinkOutcome => $this->attach($account, $entity, $user, $by, $operator), 3);
        } catch (UniqueConstraintViolationException) {
            // Two users of the same entity at once: the index kept the first.
            return LinkOutcome::AlreadyHasOne;
        }
    }

    /**
     * @param  FinancieroUser  $user
     */
    private function attach(IdentityAccount $account, Entity $entity, array $user, string $by, ?AdminUser $operator): LinkOutcome
    {
        $attributes = FinancieroUserImport::attributes($user);
        $key = ['entity_id' => $entity->getKey(), 'financiero_user_id' => $user['id']];

        IdentityFinancieroUser::query()->createOrFirst($key, [...$attributes, 'imported_at' => now()]);
        // Locked, so a second request for the same user waits and sees this one's link.
        $row = IdentityFinancieroUser::query()->where($key)->with('account')->lockForUpdate()->sole();

        if (IdentityFinancieroUser::query()->whereBelongsTo($account, 'account')->whereBelongsTo($entity)->whereKeyNot($row->getKey())->exists()) {
            return LinkOutcome::AlreadyHasOne;
        }

        $previous = $row->account;

        if ($previous?->is($account)) {
            $row->update($attributes);

            return LinkOutcome::Linked;
        }

        // With another number the user changed hands: the old link no longer
        // works, and who knows its password today is its owner. An operator
        // undoes the old link first.
        if ($previous !== null && ($by !== IdentityFinancieroUser::LINKED_BY_PASSWORD || $row->isStillPerson($user['document'], $attributes['document_number']))) {
            return LinkOutcome::TakenByAnother;
        }

        $row->update([
            ...$attributes,
            'identity_account_id' => $account->getKey(),
            'linked_at' => now(),
            'linked_by' => $by,
        ]);

        IdentityAudit::record('access_linked', $entity, "{$user['username']} → {$account->email}", [
            'identity_account_id' => $account->getKey(),
            'financiero_user_id' => $user['id'],
            'linked_by' => $by,
            'number' => DocumentNumber::lastDigits($attributes['document_number']),
            'previous_account_id' => $previous?->getKey(),
        ], $operator ?? $account);

        return LinkOutcome::Linked;
    }
}
