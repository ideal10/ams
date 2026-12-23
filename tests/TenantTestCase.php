<?php

namespace Tests;

use App\Enums\TenantFeature;
use App\Jobs\DeleteTenantStorage;
use App\Models\Tenant;
use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\Financiero\FinancieroBridgeState;
use App\Office\Services\Financiero\Bridge\Contract;
use Database\Factories\EntityFactory;
use Database\Factories\Office\Models\EntitySettingFactory;
use Database\Factories\TenantFactory;
use Illuminate\Foundation\Testing\DatabaseTruncation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PDO;
use Stancl\Tenancy\Events\TenantCreated;

/**
 * Base class for tests that need an initialized tenant.
 *
 * Provisioning a tenant database means running every tenant migration, which
 * dominated the suite's run time when it happened once per test. Instead, each
 * test process provisions a single tenant database (the first test that needs
 * it), and every later test only resets it: dirty tables are truncated and the
 * tenant and domain rows are recreated against the same database. The central
 * schema is built once per process by {@see DatabaseTruncation}, which also
 * moves parallel workers onto their own central database.
 *
 * If a test changes the tenant schema (drops a table or a column), the next
 * test detects the drift and re-provisions the database from scratch.
 */
class TenantTestCase extends TestCase
{
    use DatabaseTruncation;

    protected ?Tenant $tenant = null;

    protected ?string $tenantId = null;

    /** Id of the tenant whose database this process provisioned, once it has. */
    private static ?string $provisionedTenantId = null;

    /**
     * Tables the freshly migrated tenant database contains.
     *
     * @var list<string>
     */
    private static array $baselineTables = [];

    /**
     * Columns of those tables, as `table.column`, sorted.
     *
     * @var list<string>
     */
    private static array $baselineColumns = [];

    /**
     * Rows the tenant migrations seed (permission catalog, default roles),
     * keyed by table, restored after every reset.
     *
     * @var array<string, list<array<string, mixed>>>
     */
    private static array $baselineRows = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->initializeTenancy();
    }

    /**
     * Turns features on for the test's tenant; every feature when none is named.
     */
    protected function enableTenantFeatures(TenantFeature ...$features): void
    {
        foreach ($features === [] ? TenantFeature::cases() : $features as $feature) {
            $feature->activate($this->tenant);
        }
    }

    protected function tearDown(): void
    {
        tenancy()->end();

        if ($this->tenant !== null) {
            (new DeleteTenantStorage($this->tenant))->handle();

            // A test that deletes the tenant also drops the shared database.
            if (Tenant::find($this->tenantId) === null) {
                self::$provisionedTenantId = null;
            }
        }

        $this->truncateTablesForAllConnections();

        parent::tearDown();
    }

    public function initializeTenancy()
    {
        config([
            'tenancy.queue_database_creation' => false,
        ]);

        $databaseIsProvisioned = self::$provisionedTenantId !== null;

        $this->tenantId = self::$provisionedTenantId ??= (string) Str::ulid();

        $this->tenant = $databaseIsProvisioned
            ? $this->createTenantWithoutProvisioning()
            : $this->createProvisionedTenant();

        $this->tenant->domains()->create([
            'domain' => 'testing',
        ]);

        // Office and Counter only answer for an entity that enables them.
        EntityFactory::new()->forTenant($this->tenant)->create(['slug' => 'testing']);

        tenancy()->initialize($this->tenant);

        if (! $databaseIsProvisioned) {
            self::$baselineTables = $this->tenantTables();
            self::$baselineColumns = $this->tenantColumns();
            self::$baselineRows = $this->tenantRows(self::$baselineTables);
        } elseif (! $this->resetTenantDatabase()) {
            $this->reprovisionTenantDatabase();
        }

        $tenantHost = 'testing.'.config('tenancy.central_domains')[0];
        // The entity's business settings live in the tenant database. Tests
        // start with a filled-in row, as every provisioned entity has one.
        activity()->withoutLogging(fn () => EntitySetting::write(EntitySettingFactory::new()->definition()));

        // AMS asks an unknown Financiero what it is before the first message.
        $this->financieroSpeaks(contract: 0);

        $this->baseUrl = "http://{$tenantHost}";
        $this->app['url']->forceRootUrl("http://{$tenantHost}");
    }

    /**
     * Update the entity's settings row, as its staff would in Office.
     *
     * @param  array<string, mixed>  $values
     */
    protected function updateEntitySettings(array $values): void
    {
        EntitySetting::write($values);
    }

    /**
     * What the entity's Financiero last said it is: from before the contract
     * (0) unless told otherwise.
     *
     * @param  list<string>  $capabilities
     */
    protected function financieroSpeaks(?int $contract = Contract::VERSION, array $capabilities = ['booking_cycles', 'electronic_reversal', 'invoice_state']): void
    {
        FinancieroBridgeState::current()->update([
            'contract' => $contract,
            'capabilities' => $contract >= Contract::VERSION ? $capabilities : [],
            'checked_at' => $contract === null ? null : now(),
        ]);
    }

    private function createProvisionedTenant(): Tenant
    {
        $this->dropTenantDatabaseOnShutdown();

        return TenantFactory::new()->create(['id' => $this->tenantId]);
    }

    /**
     * Create the tenant row without the listeners that create and migrate its
     * database, which already exists from an earlier test in this process.
     */
    private function createTenantWithoutProvisioning(): Tenant
    {
        $events = $this->app['events'];
        $listeners = $events->getRawListeners()[TenantCreated::class] ?? [];

        $events->forget(TenantCreated::class);

        try {
            return TenantFactory::new()->create(['id' => $this->tenantId]);
        } finally {
            foreach ($listeners as $listener) {
                $events->listen(TenantCreated::class, $listener);
            }
        }
    }

    /**
     * Empty the tenant tables earlier tests wrote to.
     *
     * @return bool False when the schema drifted and the database must be rebuilt.
     */
    private function resetTenantDatabase(): bool
    {
        $tables = $this->tenantTables();

        if (array_diff(self::$baselineTables, $tables) !== [] || array_diff(self::$baselineColumns, $this->tenantColumns()) !== []) {
            return false;
        }

        $connection = DB::connection();
        $migrationsTable = 'migrations';

        $withAutoIncrementAdvanced = array_column($connection->select(
            'select table_name as name from information_schema.tables where table_schema = database() and auto_increment > 1'
        ), 'name');

        $schema = $connection->getSchemaBuilder();

        $schema->withoutForeignKeyConstraints(function () use ($connection, $schema, $tables, $withAutoIncrementAdvanced, $migrationsTable): void {
            foreach (array_diff($tables, self::$baselineTables) as $extraTable) {
                $schema->drop($extraTable);
            }

            foreach (self::$baselineTables as $table) {
                if ($table === $migrationsTable) {
                    continue;
                }

                if (in_array($table, $withAutoIncrementAdvanced, true) || $connection->table($table)->exists()) {
                    $connection->table($table)->truncate();
                }

                foreach (array_chunk(self::$baselineRows[$table] ?? [], 200) as $rows) {
                    $connection->table($table)->insert($rows);
                }
            }
        });

        return true;
    }

    private function reprovisionTenantDatabase(): void
    {
        tenancy()->end();

        $this->tenant->database()->manager()->deleteDatabase($this->tenant);

        event(new TenantCreated($this->tenant));

        tenancy()->initialize($this->tenant);
    }

    /**
     * @param  list<string>  $tables
     * @return array<string, list<array<string, mixed>>>
     */
    private function tenantRows(array $tables): array
    {
        $rows = [];

        foreach (array_diff($tables, ['migrations']) as $table) {
            $tableRows = DB::table($table)->get()->map(fn (object $row): array => (array) $row)->all();

            if ($tableRows !== []) {
                $rows[$table] = $tableRows;
            }
        }

        return $rows;
    }

    /**
     * @return list<string>
     */
    private function tenantTables(): array
    {
        return array_column(DB::connection()->select(
            "select table_name as name from information_schema.tables where table_schema = database() and table_type = 'BASE TABLE'"
        ), 'name');
    }

    /**
     * @return list<string>
     */
    private function tenantColumns(): array
    {
        return array_column(DB::connection()->select(
            "select concat(table_name, '.', column_name) as name from information_schema.columns where table_schema = database() order by name"
        ), 'name');
    }

    /**
     * Drop this process's tenant database and storage once it finishes, since
     * no test deletes the tenant any more.
     */
    private function dropTenantDatabaseOnShutdown(): void
    {
        $central = config('database.connections.'.config('tenancy.database.central_connection'));
        $databaseName = config('tenancy.database.prefix').$this->tenantId.config('tenancy.database.suffix');
        $storagePath = storage_path(config('tenancy.filesystem.suffix_base').$this->tenantId);

        register_shutdown_function(function () use ($central, $databaseName, $storagePath): void {
            $pdo = new PDO(
                "mysql:host={$central['host']};port={$central['port']}",
                $central['username'],
                $central['password'],
            );
            $pdo->exec('DROP DATABASE IF EXISTS `'.str_replace('`', '``', $databaseName).'`');

            if (is_dir($storagePath)) {
                exec('rm -rf '.escapeshellarg($storagePath));
            }
        });
    }
}
