<?php

namespace App\Console\Commands;

use App\Enums\EntityLinkKind;
use App\Models\Entity;
use Illuminate\Console\Command;
use Illuminate\Database\ConnectionInterface;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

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
    ];

    /** Uploaded folder renamed on import: legacy => central. */
    private const MOVED_FOLDERS = ['componentes' => 'product-modules'];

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

        foreach ([...self::TABLES, 'entity_links' => 'entity_links'] as $target) {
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
                $rows = $legacy->table($source)->orderBy('id')->get()->map(fn ($row) => $this->mapRow($source, (array) $row));

                foreach ($rows->chunk(200) as $chunk) {
                    DB::table($target)->insert($chunk->all());
                }

                $report[] = [$source, $target, $rows->count(), DB::table($target)->count()];
            }

            [$entityIds, $entityReport] = $this->importEntities($legacy);
            [$linkReport, $skipped] = $this->importSubEntities($legacy, $entityIds);
            array_push($report, $entityReport, ...$linkReport);

            $imported = 0;

            foreach ($legacy->table('users')->orderBy('id')->get() as $user) {
                if (DB::table('admin_users')->where('username', $user->username)->exists()) {
                    $collisions[] = $user->username;

                    continue;
                }

                DB::table('admin_users')->insert([
                    'name' => $user->name,
                    'username' => $user->username,
                    'password' => $user->password,
                    'locale' => $user->locale ?? 'es',
                    'created_at' => $user->created_at,
                    'updated_at' => $user->updated_at,
                ]);
                $imported++;
            }

            $report[] = ['users', 'admin_users', $legacy->table('users')->count(), $imported];

            $dryRun ? DB::rollBack() : DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();

            throw $e;
        }

        $this->table(['Legacy', 'Central', 'Source rows', 'Imported'], $report);

        if ($collisions !== []) {
            $this->warn('Admin usernames already present, not overwritten: '.implode(', ', $collisions));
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
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function mapRow(string $source, array $row): array
    {
        if ($source === 'componentes') {
            $row['content'] = $this->rewriteContentPaths($row['content'] ?? null);
        }

        return $row;
    }

    /** Editor-uploaded images moved with their folder: /storage/componentes/ → /storage/product-modules/. */
    private function rewriteContentPaths(?string $content): ?string
    {
        return $content === null ? null : str_replace('/storage/componentes/', '/storage/product-modules/', $content);
    }

    private function copyFiles(string $sourceStorage, bool $dryRun): int
    {
        $disk = Storage::disk('public');
        $copied = 0;

        foreach (File::allFiles($sourceStorage) as $file) {
            $relative = str_replace(DIRECTORY_SEPARATOR, '/', $file->getRelativePathname());

            foreach (self::MOVED_FOLDERS as $from => $to) {
                if (str_starts_with($relative, $from.'/')) {
                    $relative = $to.substr($relative, strlen($from));
                }
            }

            if (! $dryRun) {
                $disk->putFileAs(dirname($relative) === '.' ? '' : dirname($relative), new \Illuminate\Http\File($file->getRealPath()), basename($relative));
            }

            $copied++;
        }

        return $copied;
    }
}
