<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;

/**
 * One-off import of the standalone ideal-10.com app (SQLite database plus its
 * `storage/app/public` folder) into the central site-content tables and
 * `admin_users`. Row ids are kept so client/entity relations still match.
 */
class ImportLegacySite extends Command
{
    protected $signature = 'site:import-legacy
        {--source-db= : Path to the legacy SQLite database file}
        {--source-storage= : Path to the legacy storage/app/public folder (optional)}
        {--dry-run : Report what would be imported without writing anything}';

    protected $description = 'Import the legacy ideal-10.com content, admin users and uploaded files';

    /**
     * Legacy table => central table, in dependency order.
     *
     * @var array<string, string>
     */
    private const TABLES = [
        'services' => 'services',
        'clients' => 'clients',
        'entities' => 'entities',
        'entity_links' => 'entity_links',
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

        foreach (self::TABLES as $target) {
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

        DB::beginTransaction();

        try {
            foreach (self::TABLES as $source => $target) {
                $rows = $legacy->table($source)->orderBy('id')->get()->map(fn ($row) => $this->mapRow($source, (array) $row));

                foreach ($rows->chunk(200) as $chunk) {
                    DB::table($target)->insert($chunk->all());
                }

                $report[] = [$source, $target, $rows->count(), DB::table($target)->count()];
            }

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

        if ($sourceStorage) {
            $this->line('Files: '.($dryRun ? 'would copy ' : 'copied ').$this->copyFiles((string) $sourceStorage, $dryRun).' file(s).');
        }

        $this->info($dryRun ? 'Dry run: nothing was written.' : 'Import finished.');

        return self::SUCCESS;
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
