<?php

namespace App\Services\Identity;

use App\Models\IdentityAccessRequest;
use App\Models\IdentityAccount;
use App\Models\IdentityFinancieroUser;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * Which users of an entity's Financiero may be the person who asks for
 * access, for an operator to compare. They are suggestions: what each one
 * differs in is marked, and the operator confirms with the entity.
 */
class FinancieroUserMatches
{
    private const SUGGESTIONS = 10;

    private const FOUND = 20;

    /**
     * The proved user first, then by same number, same email, a number with
     * up to two changes, and two words of the name in common.
     *
     * @return Collection<int, IdentityFinancieroUser>
     */
    public function suggest(IdentityAccessRequest $request): Collection
    {
        $account = $request->account;

        return $this->users($request)
            ->map(fn (IdentityFinancieroUser $user): array => ['user' => $user, 'rank' => match (true) {
                $user->financiero_user_id === $request->proved_financiero_user_id => 0,
                $this->sameNumber($user, $account) => 1,
                $this->sameEmail($user, $account) => 2,
                $this->similarNumber($user, $account) => 3,
                count(array_intersect($this->words($user->name), $this->words($account->name))) >= 2 => 4,
                default => null,
            }])
            ->whereNotNull('rank')
            ->sortBy([['rank', 'asc'], ['user.name', 'asc']])
            ->take(self::SUGGESTIONS)
            ->pluck('user')->values();
    }

    /**
     * Any user of the entity by name, username, number or email.
     *
     * @return Collection<int, IdentityFinancieroUser>
     */
    public function search(IdentityAccessRequest $request, string $text): Collection
    {
        $number = DocumentNumber::normalize($text);

        return $this->users($request)
            ->filter(fn (IdentityFinancieroUser $user): bool => ($number !== null && str_contains((string) $user->document_number, $number))
                || Str::contains(Str::lower(Str::ascii("{$user->name} {$user->username} {$user->document} {$user->email}")), Str::lower(Str::ascii(trim($text)))))
            ->sortBy('name')->take(self::FOUND)->values();
    }

    /**
     * What of the user is not what the account says.
     *
     * @return array{number: bool, name: bool, email: bool}
     */
    public function differences(IdentityFinancieroUser $user, IdentityAccount $account): array
    {
        $words = [$this->words($user->name), $this->words($account->name)];

        return [
            'number' => ! $this->sameNumber($user, $account),
            'name' => array_diff(...$words) !== [] || array_diff(...array_reverse($words)) !== [],
            'email' => ! $this->sameEmail($user, $account),
        ];
    }

    /**
     * @return Collection<int, IdentityFinancieroUser>
     */
    private function users(IdentityAccessRequest $request): Collection
    {
        return IdentityFinancieroUser::query()->where('entity_id', $request->entity_id)->with('account')->get()->toBase();
    }

    private function sameNumber(IdentityFinancieroUser $user, IdentityAccount $account): bool
    {
        return $account->document_number !== null && $user->document_number === $account->document_number;
    }

    private function sameEmail(IdentityFinancieroUser $user, IdentityAccount $account): bool
    {
        return Str::lower(trim((string) $user->email)) === $account->email;
    }

    private function similarNumber(IdentityFinancieroUser $user, IdentityAccount $account): bool
    {
        return strlen((string) $user->document_number) >= 6 && strlen((string) $account->document_number) >= 6
            && levenshtein($user->document_number, $account->document_number) <= 2;
    }

    /**
     * @return list<string>
     */
    private function words(string $name): array
    {
        return array_values(array_unique(preg_split('/[^a-z0-9]+/', Str::lower(Str::ascii($name)), -1, PREG_SPLIT_NO_EMPTY) ?: []));
    }
}
