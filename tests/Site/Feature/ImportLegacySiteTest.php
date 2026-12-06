<?php

namespace Tests\Site\Feature;

use App\Enums\EntityLinkKind;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Site\Models\ProductModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PDO;
use Tests\TestCase;

class ImportLegacySiteTest extends TestCase
{
    use RefreshDatabase;

    private string $workDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->workDir = sys_get_temp_dir().'/legacy-site-'.uniqid();
        File::ensureDirectoryExists($this->workDir.'/storage/componentes');
        File::ensureDirectoryExists($this->workDir.'/storage/clients');
        File::put($this->workDir.'/storage/componentes/a.png', 'png');
        File::put($this->workDir.'/storage/clients/logo.svg', '<svg/>');
        Storage::fake('public');
        $this->buildLegacyDatabase($this->workDir.'/legacy.sqlite');
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->workDir);

        parent::tearDown();
    }

    public function test_imports_content_users_and_files_keeping_ids_and_rewriting_paths(): void
    {
        AdminUser::factory()->create(['username' => 'taken']);

        $this->artisan('site:import-legacy', [
            '--source-db' => $this->workDir.'/legacy.sqlite',
            '--source-storage' => $this->workDir.'/storage',
        ])->expectsOutputToContain('already present, not overwritten: taken')->assertSuccessful();

        $this->assertSame(3, DB::table('clients')->value('id'));
        $this->assertSame(
            'See ![x](/storage/product-modules/a.png)',
            ProductModule::first()->content,
        );
        $this->assertSame(['legacy', 'taken'], DB::table('admin_users')->orderBy('username')->pluck('username')->all());
        $this->assertSame('en', AdminUser::where('username', 'legacy')->value('locale'));
        Storage::disk('public')->assertExists('product-modules/a.png');
        Storage::disk('public')->assertExists('clients/logo.svg');
    }

    public function test_merges_entities_by_slug_and_turns_sub_entities_into_child_entities(): void
    {
        $existing = Entity::factory()->create(['name' => 'Municipio de Demostración', 'slug' => 'demo']);
        Entity::factory()->create(['slug' => 'tomado']);
        Entity::factory()->create(['slug' => 'nuevo-tomado']);

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])
            ->expectsOutputToContain('"Huérfana" (legacy entity #99 does not exist)')
            ->expectsOutputToContain('"Tomado" under nuevo (its slug is already used by another entity)')
            ->assertSuccessful();

        $existing->refresh();
        $this->assertSame('Municipio de Demostración', $existing->name);
        $this->assertSame(['logo' => 'entities/demo.svg'], $existing->branding);
        $this->assertSame(3, $existing->client_id);

        $new = Entity::where('slug', 'nuevo')->sole();
        $this->assertNull($new->tenant_id);
        $this->assertNull($new->parent_id);
        $this->assertFalse($new->is_office_enabled);

        $demoChild = Entity::where('slug', 'empresa-de-servicios')->sole();
        $this->assertSame($existing->id, $demoChild->parent_id);
        $this->assertSame(EntityLinkKind::Financiero, $demoChild->links->sole()->kind);
        $this->assertSame('https://espd.ideal-10.com', $demoChild->links->sole()->href);

        $newChild = Entity::where('slug', 'nuevo-empresa-de-servicios')->sole();
        $this->assertSame($new->id, $newChild->parent_id);
        $this->assertSame(EntityLinkKind::Website, $newChild->links->sole()->kind);

        $this->assertSame(2, DB::table('entity_links')->count());
    }

    public function test_a_second_run_reuses_child_entities_of_the_same_parent(): void
    {
        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])->assertSuccessful();
        $entities = Entity::count();

        foreach (['services', 'clients', 'product_modules', 'interest_links', 'support_phones', 'entity_links'] as $table) {
            DB::table($table)->delete();
        }

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])
            ->expectsOutputToContain('0 new, 2 matched by slug')
            ->assertSuccessful();

        $this->assertSame($entities, Entity::count());
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->artisan('site:import-legacy', [
            '--source-db' => $this->workDir.'/legacy.sqlite',
            '--source-storage' => $this->workDir.'/storage',
            '--dry-run' => true,
        ])->expectsOutputToContain('Dry run')->assertSuccessful();

        $this->assertSame(0, DB::table('product_modules')->count());
        $this->assertSame(0, DB::table('entities')->count());
        $this->assertSame(0, DB::table('admin_users')->count());
        Storage::disk('public')->assertMissing('clients/logo.svg');
    }

    public function test_refuses_to_import_over_existing_content(): void
    {
        DB::table('services')->insert(['name' => 'x', 'description' => 'x', 'svg' => 'x']);

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])->assertFailed();
    }

    public function test_requires_a_source_database(): void
    {
        $this->artisan('site:import-legacy', ['--source-db' => '/nope.sqlite'])->assertExitCode(2);
    }

    private function buildLegacyDatabase(string $path): void
    {
        $pdo = new PDO('sqlite:'.$path);
        $pdo->exec('create table services (id integer primary key, name text, description text, svg text, "order" integer, created_at text, updated_at text)');
        $pdo->exec('create table clients (id integer primary key, name text, img text, original_name text, extra integer, "order" integer, created_at text, updated_at text)');
        $pdo->exec('create table entities (id integer primary key, slug text, name text, client_id integer, logo text, created_at text, updated_at text)');
        $pdo->exec('create table entity_links (id integer primary key, entity_id integer, name text, href text, client_id integer, logo text, "order" integer, created_at text, updated_at text)');
        $pdo->exec('create table componentes (id integer primary key, slug text, name text, body text, wide integer, content text, "order" integer, icon text, created_at text, updated_at text)');
        $pdo->exec('create table interest_links (id integer primary key, title text, url text, file text, original_name text, "order" integer, active integer, created_at text, updated_at text)');
        $pdo->exec('create table support_phones (id integer primary key, number text, type text, "order" integer, active integer, created_at text, updated_at text)');
        $pdo->exec('create table users (id integer primary key, name text, username text, password text, locale text, created_at text, updated_at text)');

        $pdo->exec("insert into services values (1, 'S', 'd', 'settings', 1, null, null)");
        $pdo->exec("insert into clients values (3, 'C', 'clients/logo.svg', null, 0, 1, null, null)");
        $pdo->exec("insert into entities values (7, 'demo', 'Demo', 3, 'entities/demo.svg', null, null)");
        $pdo->exec("insert into entities values (8, 'nuevo', 'Nuevo', null, null, null, null)");
        $pdo->exec("insert into entity_links values (1, 7, 'Empresa de Servicios', 'https://espd.ideal-10.com', null, null, 1, null, null)");
        $pdo->exec("insert into entity_links values (2, 8, 'Empresa de Servicios', 'https://esp.example.org', null, null, 1, null, null)");
        $pdo->exec("insert into entity_links values (3, 99, 'Huérfana', 'https://x.test', null, null, 1, null, null)");
        $pdo->exec("insert into entity_links values (4, 8, 'Tomado', 'https://x.test', null, null, 2, null, null)");
        $pdo->exec("insert into componentes values (1, 'm', 'M', 'b', 0, 'See ![x](/storage/componentes/a.png)', 1, 'settings', null, null)");
        $pdo->exec("insert into interest_links values (1, 'T', 'https://x.test', null, null, 1, 1, null, null)");
        $pdo->exec("insert into support_phones values (1, '3125863064', 'whatsapp', 1, 1, null, null)");
        $pdo->exec("insert into users values (1, 'Legacy', 'legacy', 'hash', 'en', null, null)");
        $pdo->exec("insert into users values (2, 'Taken', 'taken', 'hash', 'es', null, null)");
    }
}
