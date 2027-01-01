<?php

namespace App\Services\Identity;

use App\Models\AdminUser;
use App\Models\Entity;
use App\Models\IdentityAccessRequest;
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
    private const REQUESTS_PER_DAY = 10;

    public function __construct(
        private FinancieroUserApi $api,
        private AccountEntities $entities,
        private TokenIssuer $tokens,
    ) {}

    /**
     * Gives the user to the account. The caller has just read the user from
     * Financiero and has the proof it is theirs: its password, or an
     * operator's approval. The account is as it was when that was checked.
     *
     * @param  FinancieroUser  $user
     */
    public function link(IdentityAccount $account, Entity $entity, array $user, string $by, ?AdminUser $operator = null): LinkOutcome
    {
        try {
            return $account->getConnection()->transaction(function () use ($account, $entity, $user, $by, $operator): LinkOutcome {
                if (! $this->lockUnchanged($account)) {
                    return LinkOutcome::AccountChanged;
                }

                $outcome = $this->attach($account, $entity, $user, $by, $operator);

                // Proved by themselves: nobody has to decide it any more.
                if ($outcome === LinkOutcome::Linked) {
                    IdentityAccessRequest::query()->whereBelongsTo($account, 'account')->whereBelongsTo($entity)->open()
                        ->update(['status' => IdentityAccessRequest::CLOSED, 'decided_at' => now()]);
                }

                return $outcome;
            }, 3);
        } catch (UniqueConstraintViolationException) {
            // Two users of the same entity at once: the index kept the first.
            return LinkOutcome::AlreadyHasOne;
        }
    }

    /**
     * Asks an operator to approve an entity. An open request stays as it is.
     *
     * @param  int|null  $provedUserId  the user whose password the person typed right
     * @return bool false past the day's limit
     */
    public function request(IdentityAccount $account, Entity $entity, ?string $message, ?int $provedUserId): bool
    {
        return $account->getConnection()->transaction(function () use ($account, $entity, $message, $provedUserId): bool {
            // One at a time for each account, so two clicks leave one request.
            IdentityAccount::query()->whereKey($account->getKey())->lockForUpdate()->sole();
            $requests = IdentityAccessRequest::query()->whereBelongsTo($account, 'account');

            if ($requests->clone()->whereBelongsTo($entity)->open()->exists()) {
                return true;
            }

            if ($requests->clone()->where('created_at', '>', now()->subDay())->count() >= self::REQUESTS_PER_DAY) {
                return false;
            }

            IdentityAccessRequest::query()->create([
                'identity_account_id' => $account->getKey(),
                'entity_id' => $entity->getKey(),
                'message' => $message,
                'proved_financiero_user_id' => $provedUserId,
                'status' => IdentityAccessRequest::PENDING,
                'expires_at' => now()->addDays(IdentityAccessRequest::DAYS_OPEN),
            ]);

            return true;
        });
    }

    /**
     * Gives the person who asked the user the operator chose, as Financiero
     * has it now.
     *
     * @param  string  $shown  the user as the operator's page showed it (IdentityFinancieroUser::shownAs())
     * @param  bool  $confirmed  the operator confirmed with the entity that a user with another number is the same person
     * @return bool whether the user has the account's number
     *
     * @throws AccessRefused with the reason, and nothing changed
     */
    public function approve(IdentityAccessRequest $request, int $financieroUserId, string $shown, bool $confirmed, AdminUser $operator): bool
    {
        $account = $request->account;
        $entity = $request->entity;

        if (! $request->isOpen()) {
            throw new AccessRefused('Esta solicitud ya se decidió o venció.');
        }

        if (! $account->is_active || $account->is_support) {
            throw new AccessRefused('La cuenta no está activa o es la de soporte.');
        }

        if ($account->financieroUserIn($entity) !== null) {
            throw new AccessRefused('La cuenta ya tiene un usuario en esta entidad. Deshaz primero ese vínculo.');
        }

        try {
            $client = $this->entities->openClient($entity) ?? throw new FinancieroUnavailable('No open client.');
            $user = $this->api->user($client, $financieroUserId);
        } catch (FinancieroUnavailable $e) {
            throw new AccessRefused('Financiero no responde. Inténtalo en unos minutos.', previous: $e);
        }

        if ($user === null || ! $user['active']) {
            throw new AccessRefused('Ese usuario ya no existe o está inactivo en Financiero.');
        }

        $sameNumber = $account->document_number !== null && DocumentNumber::normalize($user['document']) === $account->document_number;

        // Another number: what the operator confirmed is the user the page showed,
        // and the copy may have been read again since.
        if (! $sameNumber && ! hash_equals(IdentityFinancieroUser::shownAs($user), $shown)) {
            throw new AccessRefused('Ese usuario cambió en Financiero. Actualiza los usuarios y revísalo de nuevo.');
        }

        if (! $sameNumber && ! $confirmed) {
            throw new AccessRefused('Ese usuario tiene otro número. Confirma con la entidad que es la misma persona.');
        }

        $account->getConnection()->transaction(function () use ($request, $account, $entity, $user, $operator): void {
            // The account before the request, the same order as when the person verifies meanwhile.
            $this->lockUnchanged($account);
            $this->decide($request, $operator, ['status' => IdentityAccessRequest::APPROVED, 'financiero_user_id' => $user['id']]);

            match ($this->link($account, $entity, $user, IdentityFinancieroUser::LINKED_BY_APPROVAL, $operator)) {
                LinkOutcome::Linked => null,
                LinkOutcome::TakenByAnother => throw new AccessRefused('Ese usuario está vinculado a :email. Deshaz primero ese vínculo.', [
                    'email' => IdentityFinancieroUser::query()->whereBelongsTo($entity)->where('financiero_user_id', $user['id'])->first()?->account?->email,
                ]),
                LinkOutcome::AlreadyHasOne => throw new AccessRefused('La cuenta ya tiene un usuario en esta entidad. Deshaz primero ese vínculo.'),
                LinkOutcome::AccountChanged => throw new AccessRefused('La cuenta cambió mientras la aprobabas. Revísala de nuevo.'),
            };
        });

        return $sameNumber;
    }

    /**
     * @throws AccessRefused when it is no longer open
     */
    public function refuse(IdentityAccessRequest $request, string $reason, AdminUser $operator): void
    {
        $request->getConnection()->transaction(function () use ($request, $reason, $operator): void {
            $this->decide($request, $operator, ['status' => IdentityAccessRequest::REFUSED, 'reason' => $reason]);
            IdentityAudit::record('access_refused', $request->entity, $request->account->email, [
                'identity_account_id' => $request->identity_account_id,
                'reason' => $reason,
            ], $operator);
        });
    }

    /**
     * Takes the user away from its account. A session already open in
     * Financiero stays until the entity deactivates the user.
     *
     * @throws AccessRefused when nobody has it
     */
    public function undo(IdentityFinancieroUser $user, string $reason, AdminUser $operator): void
    {
        $user->getConnection()->transaction(function () use ($user, $reason, $operator): void {
            $row = IdentityFinancieroUser::query()->whereKey($user->getKey())->lockForUpdate()->sole();
            $account = $row->account ?? throw new AccessRefused('Ese vínculo ya se deshizo.');

            $row->update(['identity_account_id' => null, 'linked_at' => null, 'linked_by' => null]);
            $this->tokens->revokeFor($account, $row->entity_id);
            IdentityAudit::record('access_unlinked', $row->entity, "{$row->username} ← {$account->email}", [
                'identity_account_id' => $account->getKey(),
                'financiero_user_id' => $row->financiero_user_id,
                'reason' => $reason,
            ], $operator);
        });
    }

    /**
     * Corrects an account's ID number, which the person cannot do. Only
     * without links: they were proved with the old one.
     *
     * @throws AccessRefused
     */
    public function changeNumber(IdentityAccount $account, string $written, AdminUser $operator): void
    {
        $number = DocumentNumber::normalize($written) ?? throw new AccessRefused('Ese número no es válido.');

        $account->getConnection()->transaction(function () use ($account, $number, $operator): void {
            $account = IdentityAccount::query()->whereKey($account->getKey())->lockForUpdate()->sole();

            if ($account->is_support || $account->financieroUsers()->exists()) {
                throw new AccessRefused('La cuenta tiene entidades vinculadas. Deshaz primero esos vínculos.');
            }

            $before = $account->document_number;
            $account->update(['document_number' => $number]);
            IdentityAudit::record('number_changed', $account, $account->email.' · '.DocumentNumber::lastDigits($before).' → '.DocumentNumber::lastDigits($number), causer: $operator);
        });
    }

    /**
     * Locks the account until the transaction ends, and says whether it may
     * still be linked with the number the caller compared: Financiero took a
     * while to answer.
     */
    private function lockUnchanged(IdentityAccount $account): bool
    {
        $now = IdentityAccount::query()->whereKey($account->getKey())->lockForUpdate()->first();

        return $now !== null && $now->is_active && ! $now->is_support && $now->document_number === $account->document_number;
    }

    /**
     * Marks a request that is still open, so two operators cannot both decide.
     *
     * @param  array<string, mixed>  $decision
     */
    private function decide(IdentityAccessRequest $request, AdminUser $operator, array $decision): void
    {
        $decided = IdentityAccessRequest::query()->whereKey($request->getKey())->open()
            ->update([...$decision, 'decided_by' => $operator->getKey(), 'decided_at' => now()]);

        if ($decided !== 1) {
            throw new AccessRefused('Esta solicitud ya se decidió o venció.');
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
