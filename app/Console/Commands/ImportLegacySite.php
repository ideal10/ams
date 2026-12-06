<?php

namespace App\Console\Commands;

use App\Enums\EntityLinkKind;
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
 * an existing entity by slug or become directory-only entities (no tenant).
 * Their sub-entities become child entities, each with its URL stored as a
 * product link. Rows that cannot be placed safely are reported, not guessed.
 */
class ImportLegacySite extends Command
{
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

        if ($sourceStorage) {
            $this->line('Files: '.($dryRun ? 'would copy ' : 'copied ').$this->copyFiles((string) $sourceStorage, $dryRun).' file(s).');
        }

        $this->info($dryRun ? 'Dry run: nothing was written.' : 'Import finished.');

        return self::SUCCESS;
    }

    /**
     * Match each legacy entity to a central entity with the same slug, or create
     * a directory-only one. Existing entities keep their name; they only gain
     * the legacy logo or client when they have none.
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
                $ids[$row->id] = $this->insertEntity($row->name, $row->slug, null, $row->logo, $row->client_id, $row->created_at, $row->updated_at);

                continue;
            }

            $branding = json_decode($existing->branding ?? 'null', true) ?: [];
            $changes = [];

            if (blank($branding['logo'] ?? null) && filled($row->logo)) {
                $changes['branding'] = json_encode(['logo' => $row->logo] + $branding);
            }

            if ($existing->client_id === null && $row->client_id !== null) {
                $changes['client_id'] = $row->client_id;
            }

            if ($changes !== []) {
                DB::table('entities')->where('id', $existing->id)->update($changes);
            }

            $ids[$row->id] = $existing->id;
            $matched++;
        }

        return [$ids, ['entities', 'entities', $rows->count(), $rows->count() - $matched.' new, '.$matched.' matched by slug']];
    }

    /**
     * Turn legacy sub-entities (`entity_links`) into child entities of their
     * imported parent, each with its URL as a product link. A child reuses an
     * entity with the same slug only when it already hangs from that parent;
     * otherwise the slug is prefixed with the parent's, and if that is taken
     * too the row is reported and skipped.
     *
     * @param  array<int, string>  $entityIds  legacy entity id => central entity id
     * @return array{0: list<list<string|int>>, 1: list<string>}
     */
    private function importSubEntities(ConnectionInterface $legacy, array $entityIds): array
    {
        $created = 0;
        $reused = 0;
        $links = 0;
        $skipped = [];
        $rows = $legacy->table('entity_links')->orderBy('entity_id')->orderBy('order')->orderBy('id')->get();

        foreach ($rows as $row) {
            $parentId = $entityIds[$row->entity_id] ?? null;

            if ($parentId === null) {
                $skipped[] = "\"{$row->name}\" (legacy entity #{$row->entity_id} does not exist).";

                continue;
            }

            $parentSlug = DB::table('entities')->where('id', $parentId)->value('slug');
            $childId = null;

            foreach (array_unique([Str::slug($row->name) ?: 'entidad', $parentSlug.'-'.(Str::slug($row->name) ?: 'entidad')]) as $slug) {
                $existing = DB::table('entities')->where('slug', $slug)->first();

                if ($existing === null) {
                    $childId = $this->insertEntity($row->name, $slug, $parentId, $row->logo, $row->client_id, $row->created_at, $row->updated_at);
                    $created++;

                    break;
                }

                if ($existing->parent_id === $parentId) {
                    $childId = $existing->id;
                    $reused++;

                    break;
                }
            }

            if ($childId === null) {
                $skipped[] = "\"{$row->name}\" under {$parentSlug} (its slug is already used by another entity).";

                continue;
            }

            DB::table('entity_links')->insert([
                'entity_id' => $childId,
                'kind' => $this->linkKind($row->href)->value,
                'name' => $row->name,
                'href' => $row->href,
                'client_id' => null,
                'order' => (int) DB::table('entity_links')->where('entity_id', $childId)->max('order') + 1,
                'created_at' => $row->created_at,
                'updated_at' => $row->updated_at,
            ]);
            $links++;
        }

        return [[
            ['entity_links', 'entities (children)', $rows->count(), $created.' new, '.$reused.' matched by slug'],
            ['entity_links', 'entity_links', $rows->count(), $links],
        ], $skipped];
    }

    private function insertEntity(string $name, string $slug, ?string $parentId, ?string $logo, ?int $clientId, mixed $createdAt, mixed $updatedAt): string
    {
        $id = (string) Str::ulid();

        DB::table('entities')->insert([
            'id' => $id,
            'tenant_id' => null,
            'parent_id' => $parentId,
            'name' => $name,
            'slug' => $slug,
            'is_active' => true,
            'is_office_enabled' => false,
            'is_counter_enabled' => false,
            'branding' => filled($logo) ? json_encode(['logo' => $logo]) : null,
            'client_id' => $clientId,
            'created_at' => $createdAt,
            'updated_at' => $updatedAt,
        ]);

        return $id;
    }

    /** Financiero instances are served from ideal-10.com subdomains. */
    private function linkKind(string $href): EntityLinkKind
    {
        $host = (string) parse_url($href, PHP_URL_HOST);

        return $host === 'ideal-10.com' || str_ends_with($host, '.ideal-10.com') ? EntityLinkKind::Financiero : EntityLinkKind::Website;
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
