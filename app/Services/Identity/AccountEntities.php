<?php

namespace App\Services\Identity;

use App\Models\Entity;
use App\Models\IdentityAccessRequest;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use App\Models\OAuthClient;
use Illuminate\Support\Collection;

/**
 * "Sus entidades": the entities where an account has, or may have, a
 * Financiero user. It gives the entity and a state and nothing else: whoever
 * only knows a person's ID number reaches this list.
 */
class AccountEntities
{
    /** The number exists there as an active user. */
    public const PENDING = 'pending';

    /** The person asked for approval there. */
    public const REQUESTED = 'requested';

    /** The account already has its user there. */
    public const LINKED = 'linked';

    /**
     * The clients of every entity open for registration, by entity name.
     *
     * @return Collection<int, OAuthClient>
     */
    public function open(): Collection
    {
        return OAuthClient::query()->openForRegistration()->with('entity')->get()
            ->sortBy(fn (OAuthClient $client): string => mb_strtolower($client->entity->name))->values();
    }

    public function openClient(Entity $entity): ?OAuthClient
    {
        return OAuthClient::query()->openForRegistration()->whereBelongsTo($entity)->with('entity')->first();
    }

    /**
     * The state of each of the account's entities, by entity id.
     *
     * @return array<string, string>
     */
    public function states(IdentityAccount $account): array
    {
        return [
            ...array_fill_keys($this->pending($account), self::PENDING),
            ...array_fill_keys(IdentityAccessRequest::query()->whereBelongsTo($account, 'account')->open()->pluck('entity_id')->all(), self::REQUESTED),
            ...array_fill_keys($account->financieroUsers()->pluck('entity_id')->all(), self::LINKED),
        ];
    }

    /**
     * Nothing once another account with the same number proved a user first:
     * from then on the number shows nobody else where that person works.
     *
     * @return list<string>
     */
    private function pending(IdentityAccount $account): array
    {
        if ($account->document_number === null) {
            return [];
        }

        $owner = IdentityFinancieroUser::query()
            ->whereHas('account', fn ($query) => $query->where('document_number', $account->document_number))
            ->orderBy('linked_at')->orderBy('id')
            ->value('identity_account_id');

        return $owner !== null && $owner !== $account->getKey()
            ? []
            : IdentityFinancieroUser::query()->where('document_number', $account->document_number)->where('is_active', true)->distinct()->pluck('entity_id')->all();
    }
}
