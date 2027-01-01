<?php

namespace App\Console\Commands;

use App\Models\Entity;
use App\Models\IdentityAccount;
use App\Models\IdentityMembership;
use App\Office\Models\OfficeUser;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

/**
 * Gives every Office user of an entity's tenant a central identity account
 * and a membership for the entity (docs/plans/ideal10-oauth-sso.md, "link
 * up front"):
 *
 * - accounts are matched by email (lowercase); a user without an email is
 *   skipped and listed;
 * - a new account copies the Office user's password hash, so people keep
 *   their password; an account that already has one keeps it, and the
 *   support account only gets its own by mail (`identity:support`);
 * - the membership stores the Office user's ULID and role names (the `roles`
 *   claim), refreshed on every run;
 * - memberships whose Office user no longer exists are deactivated.
 *
 * Re-running is safe. Nothing is written in the tenant database.
 */
class LinkOfficeUsersToIdentityAccounts extends Command
{
    protected $signature = 'identity:link-office-users
        {entity : Entity id, slug or subdomain}
        {--dry-run : Report what would change without writing}';

    protected $description = "Create or link central identity accounts for an entity's Office users";

    public function handle(): int
    {
        $key = (string) $this->argument('entity');
        $entity = Entity::findByKey($key);

        if ($entity === null || $entity->tenant === null) {
            $this->error("No entity with a tenant matches [{$key}].");

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');

        /** @var list<array{id: string, name: string, email: string|null, password: string|null, roles: list<string>}> $officeUsers */
        $officeUsers = $entity->tenant->run(fn (): array => OfficeUser::query()->with('roles')->orderBy('name')->get()
            ->map(fn (OfficeUser $user): array => [
                'id' => $user->getKey(),
                'name' => $user->name,
                'email' => blank($user->email) ? null : Str::lower(trim($user->email)),
                'password' => $user->getRawOriginal('password'),
                'roles' => $user->getRoleNames()->values()->all(),
            ])->all());

        $rows = [];
        $linkedIds = array_column($officeUsers, 'id');

        foreach ($officeUsers as $officeUser) {
            $rows[] = [$officeUser['name'], $officeUser['email'] ?? '—', $this->link($entity, $officeUser, $linkedIds, $dryRun)];
        }
        $stale = IdentityMembership::query()
            ->where('entity_id', $entity->getKey())
            ->whereNotNull('office_user_id')
            ->whereNotIn('office_user_id', $linkedIds)
            ->where('is_active', true);

        foreach ((clone $stale)->with('account')->get() as $membership) {
            $rows[] = [$membership->account?->name ?? '?', $membership->account?->email ?? '?', 'deactivated (Office user gone)'];
        }

        if (! $dryRun) {
            $stale->update(['is_active' => false]);
        }

        $this->table(['Office user', 'Email', 'Result'], $rows);

        if ($dryRun) {
            $this->warn('Dry run: nothing was written.');
        }

        return self::SUCCESS;
    }

    /**
     * @param  array{id: string, name: string, email: string|null, password: string|null, roles: list<string>}  $officeUser
     * @param  list<string>  $officeUserIds  every Office user of the tenant
     */
    private function link(Entity $entity, array $officeUser, array $officeUserIds, bool $dryRun): string
    {
        if ($officeUser['email'] === null) {
            return 'skipped (no email)';
        }

        $existingLink = IdentityMembership::query()
            ->where('entity_id', $entity->getKey())
            ->where('office_user_id', $officeUser['id'])
            ->with('account')
            ->first();

        if ($existingLink !== null && $existingLink->account?->email !== $officeUser['email']) {
            return 'conflict: already linked to '.($existingLink->account?->email ?? '?');
        }

        $account = IdentityAccount::query()->where('email', $officeUser['email'])->first();
        $result = $account === null ? 'account created' : 'account linked';

        $otherLink = $account === null ? null : IdentityMembership::query()
            ->where('identity_account_id', $account->getKey())
            ->where('entity_id', $entity->getKey())
            ->value('office_user_id');

        if ($otherLink !== null && $otherLink !== $officeUser['id'] && in_array($otherLink, $officeUserIds, true)) {
            return 'conflict: another Office user has the same email';
        }

        if ($dryRun) {
            return $result;
        }

        if ($account === null) {
            $account = IdentityAccount::query()->create([
                'name' => $officeUser['name'],
                'email' => $officeUser['email'],
            ]);
        }

        // Copy the hash as is: the query builder skips the `hashed` cast,
        // which would refuse a hash made with other bcrypt settings.
        if ($account->password === null && ! $account->is_support && filled($officeUser['password'])) {
            IdentityAccount::query()->whereKey($account->getKey())->update(['password' => $officeUser['password']]);
            $result .= ', password copied';
        }

        IdentityMembership::query()->updateOrCreate(
            ['identity_account_id' => $account->getKey(), 'entity_id' => $entity->getKey()],
            ['office_user_id' => $officeUser['id'], 'roles' => $officeUser['roles'], 'is_active' => true],
        );

        return $result;
    }
}
