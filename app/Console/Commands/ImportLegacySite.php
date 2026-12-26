<?php

namespace App\Console\Commands;

use App\Enums\AdminRoleName;
use App\Enums\EntityLinkKind;
use App\Models\AdminUser;
use App\Models\Entity;
use App\AdminPermissions;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

/**
 * One-off import of the standalone ideal-10.com app (SQLite database plus its
 * `storage/app/public` folder) into the central site-content tables and
 * `admin_users`. Content row ids are kept so client relations still match.
 *
 * ideal-10 entities merge into the ecosystem-wide `entities` table: they match
 * an existing entity by slug or become directory-only entities (no tenant),
 * and are listed in the Site directory. A sub-entity whose link is a
 * `*.ideal-10.com` host is an organization with its own Financiero: it becomes
 * a child entity with that subdomain (matched by subdomain, then slug), and
 * its link is not stored because the Financiero URL is built from the
 * subdomain. Any other sub-entity link becomes a product link of the parent.
 * Rows that cannot be placed safely are reported, not guessed.
 *
 * Users bring their optional email, temporary-password flag and role; roles
 * move to the `admin` guard with their permissions. The data policy versions
 * and the contact messages are legal records and keep their ids.
 *
 * Financiero's help and general publications come along; the tokens it read
 * them with do not, since it reads them through the AMS bridge now.
 */
class ImportLegacySite extends Command
{
    /**
     * Legacy entities and organizations that matched no existing entity.
     *
     * @var list<string>
     */
    private array $unmatched = [];

    protected $signature = 'site:import-legacy
        {--source-db= : Path to the legacy SQLite database file}
        {--source-storage= : Path to the legacy storage/app/public folder (optional)}
        {--dry-run : Report what would be imported without writing anything}';

    protected $description = 'Import the legacy ideal-10.com content, admin users and uploaded files';

    /**
     * Legacy table => central table copied row by row, in dependency order.
     *
     * @var array<string, string>
     */
    private const TABLES = [
        'services' => 'services',
        'clients' => 'clients',
        'componentes' => 'product_modules',
        'interest_links' => 'interest_links',
        'support_phones' => 'support_phones',
        'help_modules' => 'help_modules',
        'help_articles' => 'help_articles',
        'publications' => 'publications',
    ];

    /** Tables ideal-10.com gained late: a database from before them still imports. */
    private const LATE_TABLES = ['help_modules', 'help_articles', 'publications'];

    /**
     * Legal records copied with their ids (legacy => central): the data policy
     * versions and the contact messages that accepted them.
     *
     * @var array<string, string>
     */
    private const RECORD_TABLES = [
        'privacy_policy_versions' => 'privacy_policy_versions',
        'contact_messages' => 'contact_messages',
    ];

    /** Contact message columns renamed to English: legacy => central. */
    private const CONTACT_MESSAGE_COLUMNS = [
        'nombre' => 'first_name',
        'apellido' => 'last_name',
        'entidad' => 'organization',
        'telefono' => 'phone',
    ];

    /** Permission sections renamed in AMS: legacy => central. */
    private const RENAMED_SECTIONS = ['componentes' => 'product-modules'];

    /** Uploaded folder renamed on import: legacy => central, the deeper ones first. */
    private const MOVED_FOLDERS = [
        'componentes' => 'product-modules',
        'ayuda' => 'help-articles',
        'publicaciones/portadas' => 'publications/covers',
        'publicaciones' => 'publications',
    ];

    /** Financiero deployments are served from subdomains of this domain. */
    private const FINANCIERO_DOMAIN = 'ideal-10.com';

    public function handle(): int
    {
        $sourceDb = (string) $this->option('source-db');

        if ($sourceDb === '' || ! is_file($sourceDb)) {
            $this->error('--source-db must point to the legacy SQLite file.');

            return self::INVALID;
        }

        $sourceStorage = $this->option('source-storage');

        if ($sourceStorage && ! is_dir($sourceStorage)) {
            $this->error("--source-storage [{$sourceStorage}] is not a directory.");

            return self::INVALID;
        }

        foreach ([...self::TABLES, 'entity_links' => 'entity_links', ...self::RECORD_TABLES] as $target) {
            if (DB::table($target)->exists()) {
                $this->error("Central table [{$target}] is not empty; the import only runs on a fresh site.");

                return self::FAILURE;
            }
        }

        Config::set('database.connections.legacy_site', [
            'driver' => 'sqlite',
            'database' => $sourceDb,
            'prefix' => '',
            'foreign_key_constraints' => false,
        ]);
        $legacy = DB::connection('legacy_site');

        $dryRun = (bool) $this->option('dry-run');
        $report = [];
        $collisions = [];
        $skipped = [];

        DB::beginTransaction();

        try {
            foreach (self::TABLES as $source => $target) {
                if (in_array($source, self::LATE_TABLES, true) && ! $legacy->getSchemaBuilder()->hasTable($source)) {
                    $report[] = [$source, $target, 'absent', 0];

                    continue;
                }

                $rows = $legacy->table($source)->orderBy('id')->get()->map(fn ($row) => $this->mapRow($source, (array) $row));

                foreach ($rows->chunk(200) as $chunk) {
                    DB::table($target)->insert($chunk->all());
                }

                $report[] = [$source, $target, $rows->count(), DB::table($target)->count()];
            }

            [$entityIds, $entityReport] = $this->importEntities($legacy);
            [$linkReport, $skipped] = $this->importSubEntities($legacy, $entityIds);
            array_push($report, $entityReport, ...$linkReport);

            [$userIds, $collisions, $droppedEmails] = $this->importUsers($legacy);
            $report[] = ['users', 'admin_users', $legacy->table('users')->count(), count($userIds)];

            array_push($report, ...$this->importRecords($legacy, $userIds));

            [$roleReport, $unknownPermissions] = $this->importRoles($legacy, $userIds);
            array_push($report, ...$roleReport);

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $this->table(['Legacy', 'Central', 'Source rows', 'Imported'], $report);

        if ($collisions !== []) {
            $this->warn('Admin usernames already present, not overwritten: '.implode(', ', $collisions));
        }

        if ($droppedEmails !== []) {
            $this->warn('Admin emails already used by another account, imported without email: '.implode(', ', $droppedEmails));
        }

        if ($unknownPermissions !== []) {
            $this->warn('Legacy permissions with no Admin section, not granted: '.implode(', ', $unknownPermissions));
        }

        if ($legacy->getSchemaBuilder()->hasTable('api_tokens') && ($tokens = $legacy->table('api_tokens')->count()) > 0) {
            $this->warn("Financiero tokens not imported: {$tokens}. Each Financiero reads the help and the publications with its bridge token.");
        }

        foreach ($skipped as $reason) {
            $this->warn("Sub-entity not imported: {$reason}");
        }

        foreach ($this->unmatched as $name) {
            $this->line("Entity not matched to an existing one, created: {$name}");
        }

        if ($sourceStorage) {
            $this->line('Files: '.($dryRun ? 'would copy ' : 'copied ').$this->copyFiles((string) $sourceStorage, $dryRun).' file(s).');
        }

        $this->info($dryRun ? 'Dry run: nothing was written.' : 'Import finished.');

        return self::SUCCESS;
    }

    /**
     * Match each legacy entity to a central entity with the same slug, or create
     * a directory-only one. Legacy entities have no link of their own, so there
     * is no subdomain to match them by. Existing entities keep their name; they
     * only gain the legacy logo or client when they have none. Every imported
     * entity is listed in the Site directory, as it was on ideal-10.com.
     *
     * @return array{0: array<int, string>, 1: list<string|int>}
     */
    private function importEntities(ConnectionInterface $legacy): array
    {
        $ids = [];
        $matched = 0;
        $rows = $legacy->table('entities')->orderBy('id')->get();

        foreach ($rows as $row) {
            $existing = DB::table('entities')->where('slug', $row->slug)->first();

            if ($existing === null) {
                $ids[$row->id] = $this->insertEntity($row->name, $row->slug, null, null, $row->logo, $row->client_id, $row->created_at, $row->updated_at);
                $this->unmatched[] = "{$row->name} ({$row->slug})";

                continue;
            }

            $this->fillExisting($existing, $row->logo, $row->client_id);
            $ids[$row->id] = $existing->id;
            $matched++;
        }

        return [$ids, ['entities', 'entities', $rows->count(), $rows->count() - $matched.' new, '.$matched.' matched by slug']];
    }

    /**
     * Place each legacy sub-entity (`entity_links` row) under its imported
     * parent. An `*.ideal-10.com` link is an organization with its own
     * Financiero: it becomes a child entity with that subdomain. Any other link
     * is a product of the parent. Rows that could mean more than one thing are
     * reported and skipped.
     *
     * @param  array<int, string>  $entityIds  legacy entity id => central entity id
     * @return array{0: list<list<string|int>>, 1: list<string>}
     */
    private function importSubEntities(ConnectionInterface $legacy, array $entityIds): array
    {
        $counts = ['new' => 0, 'subdomain' => 0, 'slug' => 0, 'parent' => 0, 'links' => 0];
        $skipped = [];
        $rows = $legacy->table('entity_links')->orderBy('entity_id')->orderBy('order')->orderBy('id')->get();

        foreach ($rows as $row) {
            $parentId = $entityIds[$row->entity_id] ?? null;

            if ($parentId === null) {
                $skipped[] = "\"{$row->name}\" (legacy entity #{$row->entity_id} does not exist).";

                continue;
            }

            $parentSlug = DB::table('entities')->where('id', $parentId)->value('slug');
            $host = $this->linkHost($row->href);

            if ($host !== self::FINANCIERO_DOMAIN && ! str_ends_with($host, '.'.self::FINANCIERO_DOMAIN)) {
                $this->insertProductLink($parentId, $row);
                $counts['links']++;

                continue;
            }

            $subdomain = $this->financieroSubdomain($host);

            if ($subdomain === null) {
                $skipped[] = "\"{$row->name}\" under {$parentSlug} (its link {$row->href} is not one Financiero subdomain).";

                continue;
            }

            $result = $this->placeOrganization($row, $parentId, $parentSlug, $subdomain);

            if (is_string($result)) {
                $skipped[] = "\"{$row->name}\" under {$parentSlug} ({$result}).";

                continue;
            }

            $counts[$result[0]]++;
        }

        return [[
            ['entity_links', 'entities (children)', $rows->count() - $counts['links'], "{$counts['new']} new, {$counts['subdomain']} matched by subdomain, {$counts['slug']} matched by slug, {$counts['parent']} are the parent itself"],
            ['entity_links', 'entity_links (parent products)', $rows->count(), $counts['links']],
        ], $skipped];
    }

    /**
     * Find or create the child entity for an organization sub-entity: first by
     * subdomain, then by slug under the same parent (the slug, then the slug
     * prefixed with the parent's). An entity found elsewhere in the tree, or a
     * slug match that already has another subdomain or a tenant, is ambiguous.
     *
     * @return array{0: 'new'|'subdomain'|'slug'|'parent'}|string The match kind, or why the row was skipped.
     */
    private function placeOrganization(object $row, string $parentId, string $parentSlug, string $subdomain): array|string
    {
        $bySubdomain = DB::table('entities')->where('subdomain', $subdomain)->first();

        if ($bySubdomain !== null) {
            if ($bySubdomain->id === $parentId) {
                return ['parent'];
            }

            if ($bySubdomain->parent_id === null && ! Entity::findOrFail($bySubdomain->id)->wouldCreateCycleWith($parentId)) {
                DB::table('entities')->where('id', $bySubdomain->id)->update(['parent_id' => $parentId]);
                $bySubdomain->parent_id = $parentId;
            }

            if ($bySubdomain->parent_id !== $parentId) {
                return "subdomain {$subdomain} belongs to an entity elsewhere in the tree";
            }

            $this->fillExisting($bySubdomain, $row->logo, $row->client_id);

            return ['subdomain'];
        }

        $baseSlug = Str::slug($row->name) ?: 'entidad';

        foreach (array_unique([$baseSlug, $parentSlug.'-'.$baseSlug]) as $slug) {
            $existing = DB::table('entities')->where('slug', $slug)->first();

            if ($existing === null) {
                $this->insertEntity($row->name, $slug, $subdomain, $parentId, $row->logo, $row->client_id, $row->created_at, $row->updated_at);
                $this->unmatched[] = "{$row->name} ({$subdomain})";

                return ['new'];
            }

            if ($existing->parent_id !== $parentId) {
                continue;
            }

            if ($existing->subdomain !== null || $existing->tenant_id !== null) {
                return "slug {$slug} matches an entity with another subdomain or a tenant";
            }

            DB::table('entities')->where('id', $existing->id)->update(['subdomain' => $subdomain]);
            $this->fillExisting($existing, $row->logo, $row->client_id);

            return ['slug'];
        }

        return 'its slug is already used by another entity';
    }

    /**
     * An existing entity keeps its data; it only gains the legacy logo or
     * client when it has none, and is listed in the Site directory.
     */
    private function fillExisting(object $existing, ?string $logo, ?int $clientId): void
    {
        $branding = json_decode($existing->branding ?? 'null', true) ?: [];
        $changes = ['is_listed' => true];

        if (blank($branding['logo'] ?? null) && filled($logo)) {
            $changes['branding'] = json_encode(['logo' => $logo] + $branding);
        }

        if ($existing->client_id === null && $clientId !== null) {
            $changes['client_id'] = $clientId;
        }

        DB::table('entities')->where('id', $existing->id)->update($changes);
    }

    /**
     * A link to another system (website, ...) shown among the parent's products.
     */
    private function insertProductLink(string $entityId, object $row): void
    {
        DB::table('entity_links')->insert([
            'entity_id' => $entityId,
            'kind' => (in_array(parse_url($row->href, PHP_URL_SCHEME), ['http', 'https'], true) ? EntityLinkKind::Website : EntityLinkKind::Other)->value,
            'name' => $row->name,
            'href' => $row->href,
            'client_id' => $row->client_id,
            'order' => (int) DB::table('entity_links')->where('entity_id', $entityId)->max('order') + 1,
            'created_at' => $row->created_at,
            'updated_at' => $row->updated_at,
        ]);
    }

    /**
     * Lowercase host of a link; ideal-10.com allowed links typed without a
     * scheme ("cubarral.ideal-10.com").
     */
    private function linkHost(string $href): string
    {
        $href = trim($href);

        return Str::lower((string) parse_url(preg_match('#^[a-z][a-z0-9+.-]*:#i', $href) ? $href : 'https://'.$href, PHP_URL_HOST));
    }

    /**
     * The Financiero subdomain of an `*.ideal-10.com` host: its first label,
     * when the host is exactly one valid DNS label below the domain.
     */
    private function financieroSubdomain(string $host): ?string
    {
        $label = Str::beforeLast($host, '.'.self::FINANCIERO_DOMAIN);

        if ($label === $host || $label === 'www' || ! preg_match(Entity::SUBDOMAIN_PATTERN, $label)) {
            return null;
        }

        return $label;
    }

    private function insertEntity(string $name, string $slug, ?string $subdomain, ?string $parentId, ?string $logo, ?int $clientId, mixed $createdAt, mixed $updatedAt): string
    {
        $id = (string) Str::ulid();

        DB::table('entities')->insert([
            'id' => $id,
            'tenant_id' => null,
            'parent_id' => $parentId,
            'name' => $name,
            'slug' => $slug,
            'subdomain' => $subdomain,
            'is_active' => true,
            'is_listed' => true,
            'is_office_enabled' => false,
            'is_counter_enabled' => false,
            'branding' => filled($logo) ? json_encode(['logo' => $logo]) : null,
            'client_id' => $clientId,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ]);

        return $id;
    }

    /**
     * Merge the legacy users into `admin_users` (bcrypt hashes kept). A taken
     * username is reported and not overwritten; that user's roles and records
     * are not linked to the existing account. A taken email is dropped, so
     * the account is still imported.
     *
     * @return array{0: array<int, int>, 1: list<string>, 2: list<string>} legacy user id => admin user id, username collisions, dropped emails
     */
    private function importUsers(ConnectionInterface $legacy): array
    {
        $ids = [];
        $collisions = [];
        $droppedEmails = [];

        foreach ($legacy->table('users')->orderBy('id')->get() as $user) {
            if (DB::table('admin_users')->where('username', $user->username)->exists()) {
                $collisions[] = $user->username;

                continue;
            }

            $email = filled($user->email ?? null) ? mb_strtolower(trim($user->email)) : null;

            if ($email !== null && DB::table('admin_users')->where('email', $email)->exists()) {
                $droppedEmails[] = "{$user->username} ({$email})";
                $email = null;
            }

            $ids[$user->id] = DB::table('admin_users')->insertGetId([
                'name' => $user->name,
                'username' => $user->username,
                'email' => $email,
                'password' => $user->password,
                'must_change_password' => (bool) ($user->must_change_password ?? false),
                'locale' => $user->locale ?? 'es',
                'created_at' => $user->created_at,
                'updated_at' => $user->updated_at,
            ]);
        }

        return [$ids, $collisions, $droppedEmails];
    }

    /**
     * Copy the data policy versions and the contact messages with their ids:
     * they are legal records, and each message points to the version its
     * sender accepted. Who published or withdrew a version is linked through
     * the imported users (their names are kept as text either way). Legacy
     * databases from before these tables existed are skipped.
     *
     * @param  array<int, int>  $userIds  legacy user id => admin user id
     * @return list<list<string|int>>
     */
    private function importRecords(ConnectionInterface $legacy, array $userIds): array
    {
        $report = [];

        foreach (self::RECORD_TABLES as $source => $target) {
            if (! $legacy->getSchemaBuilder()->hasTable($source)) {
                $report[] = [$source, $target, 'absent', 0];

                continue;
            }

            $columns = DB::getSchemaBuilder()->getColumnListing($target);
            $rows = $legacy->table($source)->orderBy('id')->get()->map(function (object $row) use ($source, $userIds, $columns): array {
                $row = (array) $row;

                if ($source === 'contact_messages') {
                    foreach (self::CONTACT_MESSAGE_COLUMNS as $from => $to) {
                        $row[$to] = $row[$from] ?? '';
                    }
                }

                if ($source === 'privacy_policy_versions') {
                    foreach (['published_by_id', 'withdrawn_by_id'] as $column) {
                        $row[$column] = isset($row[$column]) ? ($userIds[$row[$column]] ?? null) : null;
                    }
                }

                return array_intersect_key($row, array_flip($columns));
            });

            foreach ($rows->chunk(200) as $chunk) {
                DB::table($target)->insert($chunk->all());
            }

            $report[] = [$source, $target, $rows->count(), $rows->count()];
        }

        return $report;
    }

    /**
     * Import the legacy roles onto the `admin` guard (matched by name, so the
     * Super admin role is reused), their permissions (sections renamed in AMS
     * are mapped; permissions with no Admin section are reported) and the
     * roles of the imported users.
     *
     * @param  array<int, int>  $userIds  legacy user id => admin user id
     * @return array{0: list<list<string|int>>, 1: list<string>}
     */
    private function importRoles(ConnectionInterface $legacy, array $userIds): array
    {
        $schema = $legacy->getSchemaBuilder();

        if (! $schema->hasTable('roles') || ! $schema->hasTable('model_has_roles')) {
            return [[['roles', 'roles (guard admin)', 'absent', 0]], []];
        }

        AdminPermissions::sync();

        $roleIds = [];
        $newRoles = 0;
        $legacyRoles = $legacy->table('roles')->orderBy('id')->get();

        foreach ($legacyRoles as $role) {
            $existing = DB::table('roles')->where('name', $role->name)->where('guard_name', AdminRoleName::GUARD)->value('id');

            if ($existing === null) {
                $existing = DB::table('roles')->insertGetId([
                    'name' => $role->name,
                    'guard_name' => AdminRoleName::GUARD,
                    'created_at' => $role->created_at,
                    'updated_at' => $role->updated_at,
                ]);
                $newRoles++;
            }

            $roleIds[$role->id] = $existing;
        }

        $permissionIds = DB::table('permissions')->where('guard_name', AdminRoleName::GUARD)->pluck('id', 'name');
        $legacyPermissions = $schema->hasTable('permissions') ? $legacy->table('permissions')->pluck('name', 'id') : collect();
        $unknown = [];
        $grants = 0;
        $legacyGrants = $schema->hasTable('role_has_permissions') ? $legacy->table('role_has_permissions')->get() : collect();

        foreach ($legacyGrants as $grant) {
            $name = $this->centralPermissionName((string) ($legacyPermissions[$grant->permission_id] ?? ''));
            $roleId = $roleIds[$grant->role_id] ?? null;

            if (! isset($permissionIds[$name])) {
                $unknown[] = $name;

                continue;
            }

            if ($roleId !== null) {
                $grants += DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $permissionIds[$name], 'role_id' => $roleId]);
            }
        }

        $assigned = 0;
        $legacyAssignments = $legacy->table('model_has_roles')->get();

        foreach ($legacyAssignments as $assignment) {
            $userId = $userIds[$assignment->model_id] ?? null;
            $roleId = $roleIds[$assignment->role_id] ?? null;

            if ($userId !== null && $roleId !== null) {
                $assigned += DB::table('model_has_roles')->insertOrIgnore([
                    'role_id' => $roleId,
                    'model_type' => (new AdminUser)->getMorphClass(),
                    'model_id' => $userId,
                ]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return [[
            ['roles', 'roles (guard admin)', $legacyRoles->count(), $newRoles.' new, '.($legacyRoles->count() - $newRoles).' matched by name'],
            ['role_has_permissions', 'role_has_permissions', $legacyGrants->count(), $grants],
            ['model_has_roles', 'model_has_roles (imported users)', $legacyAssignments->count(), $assigned],
        ], array_values(array_unique(array_filter($unknown)))];
    }

    /** A legacy permission name with AMS's section names ("componentes.view" → "product-modules.view"). */
    private function centralPermissionName(string $name): string
    {
        [$section, $action] = array_pad(explode('.', $name, 2), 2, '');

        return isset(self::RENAMED_SECTIONS[$section]) ? self::RENAMED_SECTIONS[$section].'.'.$action : $name;
    }

    /**
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function mapRow(string $source, array $row): array
    {
        if (in_array($source, ['componentes', 'help_articles', 'publications'], true)) {
            $row['content'] = $this->rewriteContentPaths($row['content'] ?? null);
        }

        if ($source === 'publications' && filled($row['image'] ?? null)) {
            $row['image'] = $this->movedPath($row['image']);
        }

        return $row;
    }

    /** Editor-uploaded images moved with their folder: /storage/componentes/ → /storage/product-modules/. */
    private function rewriteContentPaths(?string $content): ?string
    {
        if ($content === null) {
            return null;
        }

        foreach (self::MOVED_FOLDERS as $from => $to) {
            $content = str_replace("/storage/{$from}/", "/storage/{$to}/", $content);
        }

        return $content;
    }

    /** Where a file of the public disk ends up. */
    private function movedPath(string $path): string
    {
        foreach (self::MOVED_FOLDERS as $from => $to) {
            if (str_starts_with($path, $from.'/')) {
                return $to.substr($path, strlen($from));
            }
        }

        return $path;
    }

    private function copyFiles(string $sourceStorage, bool $dryRun): int
    {
        $disk = Storage::disk('public');
        $copied = 0;

        foreach (File::allFiles($sourceStorage) as $file) {
            $relative = $this->movedPath(str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname()));

            if (! $dryRun) {
                $disk->putFileAs(dirname($relative) === '.' ? '' : dirname($relative), new \Illuminate\Http\File($file->getRealPath()), basename($relative));
            }

            $copied++;
        }

        return $copied;
    }
}
