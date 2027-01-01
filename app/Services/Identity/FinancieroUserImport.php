<?php

namespace App\Services\Identity;

use App\Models\IdentityFinancieroUser;
use App\Models\OAuthClient;
use Illuminate\Support\Facades\DB;

/**
 * Copies the users of one entity's Financiero, so a person's ID number finds
 * their entities. The first complete import opens the entity's registration.
 *
 * A user that already belongs to someone keeps its data while its document
 * says another person: only `is_active` follows, and the change is reported.
 * Financiero refuses that user anyway, because the token carries the old
 * document.
 *
 * @phpstan-import-type FinancieroUser from FinancieroUserApi
 */
class FinancieroUserImport
{
    /** What each count says, in the order the command prints them. */
    public const COUNTS = [
        'read' => 'read',
        'new' => 'new',
        'changed' => 'changed',
        'gone' => 'gone',
        'inactive' => 'inactive',
        'without_number' => 'without usable number',
        'with_letters' => 'number with letters',
        'repeated' => 'repeated number',
        'without_email' => 'without email',
        'linked' => 'linked',
        'pending' => 'pending',
        'changed_number' => 'linked, changed number',
    ];

    public function __construct(private FinancieroUserApi $api) {}

    /**
     * @return array<string, list<string>> usernames by count (see COUNTS)
     *
     * @throws FinancieroUnavailable with nothing written
     */
    public function run(OAuthClient $client, bool $dryRun = false): array
    {
        $startedAt = now();
        $users = $this->api->users($client);

        return DB::connection($client->getConnectionName())->transaction(function () use ($client, $users, $startedAt, $dryRun): array {
            $summary = array_fill_keys(array_keys(self::COUNTS), []);
            $rows = IdentityFinancieroUser::query()->where('entity_id', $client->entity_id)->with('account')->lockForUpdate()->get()->keyBy('financiero_user_id');
            $repeated = array_count_values(array_filter(array_map(fn (array $user): ?string => DocumentNumber::normalize($user['document']), $users)));

            foreach ($users as $user) {
                $number = DocumentNumber::normalize($user['document']);
                $row = $rows->get($user['id']) ?? new IdentityFinancieroUser(['entity_id' => $client->entity_id, 'financiero_user_id' => $user['id'], 'imported_at' => $startedAt]);
                $linked = $row->identity_account_id !== null;
                $samePerson = ! $linked || $row->isStillPerson($user['document'], $number);

                $row->is_active = $user['active'];

                if ($samePerson) {
                    $row->fill(self::attributes($user));
                }

                foreach ([
                    'read' => true,
                    'new' => ! $row->exists,
                    'changed' => $row->exists && $row->isDirty(),
                    'inactive' => ! $user['active'],
                    'without_number' => $number === null,
                    'with_letters' => $number !== null && ! ctype_digit($number),
                    'repeated' => $number !== null && $repeated[$number] > 1,
                    'without_email' => blank($user['email']),
                    'linked' => $linked,
                    'pending' => ! $linked && $user['active'],
                    'changed_number' => ! $samePerson,
                ] as $count => $counts) {
                    if ($counts) {
                        $summary[$count][] = $user['username'];
                    }
                }

                if (! $dryRun && $row->isDirty()) {
                    $row->save();
                }
            }

            // Left alone if verified while this was reading: Financiero may have created it after its page.
            $gone = $rows->whereNotIn('financiero_user_id', array_column($users, 'id'))
                ->filter(fn (IdentityFinancieroUser $row): bool => $row->is_active && ! $row->linked_at?->gte($startedAt->copy()->startOfSecond()));
            $summary['gone'] = $gone->pluck('username')->values()->all();

            if (! $dryRun) {
                IdentityFinancieroUser::query()->whereKey($gone->modelKeys())->update(['is_active' => false]);
                IdentityFinancieroUser::query()->where('entity_id', $client->entity_id)->whereIn('financiero_user_id', array_column($users, 'id'))->update(['imported_at' => $startedAt]);

                if ($client->users_imported_at === null) {
                    $client->forceFill(['users_imported_at' => now()])->save();
                }
            }

            return $summary;
        });
    }

    /**
     * What is kept of a user, as Financiero sent it, plus its number in the
     * form AMS compares.
     *
     * @param  FinancieroUser  $user
     * @return array<string, mixed>
     */
    public static function attributes(array $user): array
    {
        return [
            'document' => $user['document'],
            'document_number' => DocumentNumber::normalize($user['document']),
            'username' => $user['username'],
            'name' => $user['name'],
            'email' => $user['email'],
            'is_active' => $user['active'],
        ];
    }
}
