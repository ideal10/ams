<?php

namespace App\Services\Identity;

use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Models\IdentityMembership;

/**
 * The user claims the issuer releases, by scope, from central data only
 * (the issuer cannot read tenant databases). Shared by the ID token and the
 * userinfo endpoint so both say the same.
 *
 * - always: `sub` (the account ULID);
 * - `profile`: `name`;
 * - `email`: `email`, `email_verified`;
 * - `entity`: `entity` ({id, slug, subdomain, name}) and, when the
 *   membership is linked to an Office user, `roles` (its role names) and
 *   `office_user_id`.
 */
class IdentityClaims
{
    /**
     * @param  list<string>  $scopes
     * @return array<string, mixed>
     */
    public static function for(IdentityAccount $account, Entity $entity, array $scopes): array
    {
        $claims = ['sub' => $account->getKey()];

        if (in_array('profile', $scopes, true)) {
            $claims['name'] = $account->name;
        }

        if (in_array('email', $scopes, true)) {
            $claims['email'] = $account->email;
            $claims['email_verified'] = $account->email_verified_at !== null;
        }

        if (in_array('entity', $scopes, true)) {
            $claims['entity'] = [
                'id' => $entity->getKey(),
                'slug' => $entity->slug,
                'subdomain' => $entity->subdomain,
                'name' => $entity->name,
            ];

            $membership = IdentityMembership::query()
                ->where('identity_account_id', $account->getKey())
                ->where('entity_id', $entity->getKey())
                ->first();

            if ($membership?->office_user_id !== null) {
                $claims['office_user_id'] = $membership->office_user_id;
                $claims['roles'] = array_values($membership->roles ?? []);
            }
        }

        return $claims;
    }
}
