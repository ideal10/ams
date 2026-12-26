<?php

namespace Tests\Site\Feature;

use App\Enums\AdminRoleName;
use App\Enums\EntityLinkKind;
use App\Models\AdminUser;
use App\Models\Entity;
use App\Site\Models\ContactMessage;
use App\Site\Models\HelpArticle;
use App\Site\Models\PrivacyPolicyVersion;
use App\Site\Models\ProductModule;
use App\Site\Models\Publication;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use PDO;
use Spatie\Activitylog\Models\Activity;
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

    public function test_merges_entities_by_slug_and_turns_financiero_sub_entities_into_child_entities(): void
    {
        $existing = Entity::factory()->create(['name' => 'Municipio de Demostración', 'slug' => 'demo', 'subdomain' => 'demo']);
        $amsEntity = Entity::factory()->create(['name' => 'Alcaldía de Cubarral', 'slug' => 'alcaldia-cubarral', 'subdomain' => 'cubarral']);
        Entity::factory()->create(['slug' => 'tomado']);
        Entity::factory()->create(['slug' => 'nuevo-tomado']);

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])
            ->expectsOutputToContain('"Huérfana" (legacy entity #99 does not exist)')
            ->expectsOutputToContain('"Tomado" under nuevo (its slug is already used by another entity)')
            ->expectsOutputToContain('"Portal" under nuevo (its link https://ideal-10.com/portal is not one Financiero subdomain)')
            ->expectsOutputToContain('"Anidada" under demo (its link https://a.b.ideal-10.com is not one Financiero subdomain)')
            ->expectsOutputToContain('Entity not matched to an existing one, created: Nuevo (nuevo)')
            ->expectsOutputToContain('Entity not matched to an existing one, created: Empresa de Servicios (espd)')
            ->assertSuccessful();

        $existing->refresh();
        $this->assertSame('Municipio de Demostración', $existing->name);
        $this->assertSame(['logo' => 'entities/demo.svg'], $existing->branding);
        $this->assertSame(3, $existing->client_id);
        $this->assertTrue($existing->is_listed);
        $this->assertSame('demo', $existing->subdomain);

        $new = Entity::where('slug', 'nuevo')->sole();
        $this->assertNull($new->tenant_id);
        $this->assertNull($new->parent_id);
        $this->assertNull($new->subdomain);
        $this->assertFalse($new->is_office_enabled);
        $this->assertTrue($new->is_listed);

        // An *.ideal-10.com sub-entity is an organization: a child entity with that subdomain and no stored link.
        $financieroChild = Entity::where('slug', 'empresa-de-servicios')->sole();
        $this->assertSame($existing->id, $financieroChild->parent_id);
        $this->assertSame('espd', $financieroChild->subdomain);
        $this->assertTrue($financieroChild->is_listed);
        $this->assertCount(0, $financieroChild->links);

        // Matched by subdomain (the link was typed without a scheme): the AMS entity moves under the parent.
        $amsEntity->refresh();
        $this->assertSame($existing->id, $amsEntity->parent_id);
        $this->assertSame('Alcaldía de Cubarral', $amsEntity->name);
        $this->assertTrue($amsEntity->is_listed);

        // Any other sub-entity link is a product of the parent, not a child entity.
        $this->assertFalse(Entity::where('slug', 'nuevo-empresa-de-servicios')->exists());
        $this->assertSame(
            [['Empresa de Servicios', 'https://esp.example.org', EntityLinkKind::Website], ['Archivos', 'ftp://files.example.org', EntityLinkKind::Other]],
            $new->links->map(fn ($link) => [$link->name, $link->href, $link->kind])->all(),
        );
        $this->assertSame(2, DB::table('entity_links')->count());
        $this->assertSame(6, Entity::count(), 'the sub-entity pointing at its parent\'s own subdomain adds nothing');
    }

    public function test_a_slug_match_under_the_same_parent_gains_the_subdomain_unless_it_has_another(): void
    {
        $parent = Entity::factory()->create(['slug' => 'demo']);
        $child = Entity::factory()->create(['slug' => 'empresa-de-servicios', 'parent_id' => $parent->id]);

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])->assertSuccessful();

        $this->assertSame('espd', $child->fresh()->subdomain);
        $this->assertTrue($child->fresh()->is_listed);
    }

    public function test_an_organization_found_elsewhere_in_the_tree_is_reported(): void
    {
        $otherParent = Entity::factory()->create(['slug' => 'otra']);
        Entity::factory()->create(['slug' => 'alcaldia-cubarral', 'subdomain' => 'cubarral', 'parent_id' => $otherParent->id]);
        $parent = Entity::factory()->create(['slug' => 'demo']);
        Entity::factory()->create(['slug' => 'empresa-de-servicios', 'subdomain' => 'otro', 'parent_id' => $parent->id]);
        Entity::factory()->create(['slug' => 'demo-empresa-de-servicios', 'parent_id' => $otherParent->id]);

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])
            ->expectsOutputToContain('"Alcaldía" under demo (subdomain cubarral belongs to an entity elsewhere in the tree)')
            ->expectsOutputToContain('"Empresa de Servicios" under demo (slug empresa-de-servicios matches an entity with another subdomain or a tenant)')
            ->assertSuccessful();

        $this->assertFalse(Entity::where('subdomain', 'espd')->exists());
    }

    public function test_a_second_run_reuses_the_child_entities_and_changes_nothing(): void
    {
        Entity::factory()->create(['slug' => 'demo', 'subdomain' => 'demo']);
        Entity::factory()->create(['slug' => 'alcaldia-cubarral', 'subdomain' => 'cubarral']);

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])->assertSuccessful();
        $snapshot = fn () => DB::table('entities')->orderBy('id')->get(['id', 'parent_id', 'slug', 'subdomain', 'is_listed', 'branding', 'client_id'])->toArray();
        $entities = $snapshot();
        $links = DB::table('entity_links')->orderBy('id')->get(['entity_id', 'kind', 'name', 'href'])->toArray();

        foreach (['services', 'clients', 'product_modules', 'interest_links', 'support_phones', 'entity_links'] as $table) {
            DB::table($table)->delete();
        }

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])
            ->expectsOutputToContain('0 new, 3 matched by subdomain, 0 matched by slug, 1 are the parent itself')
            ->assertSuccessful();

        $this->assertEquals($entities, $snapshot());
        $this->assertEquals($links, DB::table('entity_links')->orderBy('id')->get(['entity_id', 'kind', 'name', 'href'])->toArray());
    }

    public function test_imports_user_emails_temporary_passwords_and_roles_on_the_admin_guard(): void
    {
        $this->addAccessAndRecordTables($this->workDir.'/legacy.sqlite');
        AdminUser::factory()->create(['username' => 'taken']);
        AdminUser::factory()->withEmail('used@example.com')->create();

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])
            ->expectsOutputToContain('imported without email: editora (used@example.com)')
            ->expectsOutputToContain('no Admin section, not granted: old-section.view')
            ->assertSuccessful();

        $legacy = AdminUser::where('username', 'legacy')->sole();
        $this->assertSame('legacy@example.com', $legacy->email);
        $this->assertTrue($legacy->must_change_password);
        $this->assertSame('Editor', $legacy->roleName());
        $this->assertTrue($legacy->can('services.view'));
        $this->assertTrue($legacy->can('product-modules.update'), 'componentes.* became product-modules.*');
        $this->assertFalse($legacy->can('services.delete'));

        $editora = AdminUser::where('username', 'editora')->sole();
        $this->assertNull($editora->email);
        $this->assertFalse($editora->must_change_password);
        $this->assertTrue($editora->isSuperAdmin(), 'the legacy Super admin role is the Admin one');

        $this->assertFalse(AdminUser::where('username', 'taken')->sole()->isSuperAdmin(), 'an existing account gains no role');
        $this->assertSame(['admin'], DB::table('roles')->distinct()->pluck('guard_name')->all());
        $this->assertSame(1, DB::table('roles')->where('name', AdminRoleName::SuperAdmin->value)->count());
    }

    public function test_imports_policy_versions_and_contact_messages_keeping_their_ids(): void
    {
        $this->addAccessAndRecordTables($this->workDir.'/legacy.sqlite');
        AdminUser::factory()->create(['username' => 'taken']);
        Activity::query()->delete();

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])->assertSuccessful();

        $version = PrivacyPolicyVersion::findOrFail(5);
        $this->assertSame(1, $version->number);
        $this->assertSame('Texto v1 {{fecha_vigencia}}', $version->content);
        $this->assertSame(AdminUser::where('username', 'legacy')->value('id'), $version->published_by_id);
        $this->assertSame('Legacy', $version->published_by_name);
        $this->assertTrue($version->isWithdrawn());
        $this->assertNull($version->withdrawn_by_id, 'its withdrawer was not imported (username taken)');
        $this->assertSame('Taken', $version->withdrawn_by_name);
        $this->assertSame('Error en el NIT', $version->withdrawal_reason);
        $this->assertNull(PrivacyPolicyVersion::current());
        $this->assertSame(6, PrivacyPolicyVersion::draft()->id);

        $message = ContactMessage::findOrFail(9);
        $this->assertSame(['Ana', 'Gómez', 'Alcaldía de Cubarral', '3001234567'], [$message->first_name, $message->last_name, $message->organization, $message->phone]);
        $this->assertTrue($message->privacyPolicyVersion->is($version));
        $this->assertFalse($message->isRead());

        $this->assertSame(0, Activity::whereIn('subject_type', ['contact_message', 'privacy_policy_version'])->count());
    }

    public function test_a_legacy_database_from_before_roles_and_records_still_imports(): void
    {
        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])
            ->expectsOutputToContain('absent')
            ->assertSuccessful();

        $this->assertNull(AdminUser::where('username', 'legacy')->value('email'));
        $this->assertSame(0, ContactMessage::count());
        $this->assertSame(0, DB::table('model_has_roles')->count());
    }

    public function test_imports_the_help_and_the_publications_with_their_images_but_not_the_tokens(): void
    {
        $this->addFinancieroTables($this->workDir.'/legacy.sqlite');
        foreach (['ayuda/paso.png', 'publicaciones/paso.png', 'publicaciones/portadas/cierre.jpg'] as $file) {
            File::ensureDirectoryExists(dirname($this->workDir.'/storage/'.$file));
            File::put($this->workDir.'/storage/'.$file, 'png');
        }

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite', '--source-storage' => $this->workDir.'/storage'])
            ->expectsOutputToContain('Financiero tokens not imported: 1.')
            ->assertSuccessful();

        $article = HelpArticle::query()->sole();
        $this->assertSame([12, 4, 'crear-un-comprobante', true], [$article->id, $article->help_module_id, $article->slug, $article->published]);
        $this->assertSame('![paso](/storage/help-articles/paso.png)', $article->content);
        $this->assertSame(1, $article->module->financiero_module_id);

        $publication = Publication::query()->sole();
        $this->assertSame('publications/covers/cierre.jpg', $publication->image);
        $this->assertSame('![paso](/storage/publications/paso.png)', $publication->content);
        $this->assertSame(['2026-12-15', null, 'urgent'], [$publication->starts_on->toDateString(), $publication->ends_on, $publication->importance]);

        Storage::disk('public')->assertExists(['help-articles/paso.png', 'publications/paso.png', 'publications/covers/cierre.jpg']);
    }

    public function test_refuses_to_import_over_existing_records(): void
    {
        PrivacyPolicyVersion::factory()->create();

        $this->artisan('site:import-legacy', ['--source-db' => $this->workDir.'/legacy.sqlite'])
            ->expectsOutputToContain('[privacy_policy_versions] is not empty')
            ->assertFailed();
    }

    public function test_dry_run_writes_nothing(): void
    {
        $this->addAccessAndRecordTables($this->workDir.'/legacy.sqlite');

        $this->artisan('site:import-legacy', [
            '--source-db' => $this->workDir.'/legacy.sqlite',
            '--source-storage' => $this->workDir.'/storage',
            '--dry-run' => true,
        ])->expectsOutputToContain('Dry run')->assertSuccessful();

        $this->assertSame(0, DB::table('product_modules')->count());
        $this->assertSame(0, DB::table('entities')->count());
        $this->assertSame(0, DB::table('admin_users')->count());
        $this->assertSame(0, DB::table('contact_messages')->count());
        $this->assertSame(0, DB::table('privacy_policy_versions')->count());
        $this->assertSame(0, DB::table('model_has_roles')->count());
        $this->assertFalse(DB::table('roles')->where('name', 'Editor')->exists());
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
        $pdo->exec("insert into entity_links values (4, 8, 'Tomado', 'https://tomado.ideal-10.com', null, null, 2, null, null)");
        $pdo->exec("insert into entity_links values (5, 7, 'Alcaldía', 'Cubarral.ideal-10.com', null, null, 2, null, null)");
        $pdo->exec("insert into entity_links values (6, 8, 'Portal', 'https://ideal-10.com/portal', null, null, 3, null, null)");
        $pdo->exec("insert into entity_links values (7, 7, 'Anidada', 'https://a.b.ideal-10.com', null, null, 3, null, null)");
        $pdo->exec("insert into entity_links values (8, 8, 'Archivos', 'ftp://files.example.org', null, null, 4, null, null)");
        $pdo->exec("insert into entity_links values (9, 7, 'Demo', 'https://demo.ideal-10.com/login', null, null, 4, null, null)");
        $pdo->exec("insert into componentes values (1, 'm', 'M', 'b', 0, 'See ![x](/storage/componentes/a.png)', 1, 'settings', null, null)");
        $pdo->exec("insert into interest_links values (1, 'T', 'https://x.test', null, null, 1, 1, null, null)");
        $pdo->exec("insert into support_phones values (1, '3125863064', 'whatsapp', 1, 1, null, null)");
        $pdo->exec("insert into users values (1, 'Legacy', 'legacy', 'hash', 'en', null, null)");
        $pdo->exec("insert into users values (2, 'Taken', 'taken', 'hash', 'es', null, null)");
    }

    /**
     * What ideal-10.com added at e5b6208: user emails and temporary
     * passwords, roles and permissions (guard `web`), the data policy
     * versions and the contact messages.
     */
    private function addAccessAndRecordTables(string $path): void
    {
        $pdo = new PDO('sqlite:'.$path);
        $pdo->exec('alter table users add column email text');
        $pdo->exec('alter table users add column must_change_password integer not null default 0');
        $pdo->exec("update users set email = ' Legacy@Example.com ', must_change_password = 1 where id = 1");
        $pdo->exec("insert into users (id, name, username, password, locale, email) values (3, 'Editora', 'editora', 'hash', 'es', 'used@example.com')");

        $pdo->exec('create table roles (id integer primary key, name text, guard_name text, created_at text, updated_at text)');
        $pdo->exec('create table permissions (id integer primary key, name text, guard_name text, created_at text, updated_at text)');
        $pdo->exec('create table role_has_permissions (permission_id integer, role_id integer)');
        $pdo->exec('create table model_has_roles (role_id integer, model_type text, model_id integer)');
        $pdo->exec("insert into roles values (1, 'Super admin', 'web', null, null), (2, 'Editor', 'web', null, null)");
        $pdo->exec("insert into permissions values (1, 'services.view', 'web', null, null), (2, 'componentes.update', 'web', null, null), (3, 'old-section.view', 'web', null, null)");
        $pdo->exec('insert into role_has_permissions values (1, 2), (2, 2), (3, 2)');
        $pdo->exec("insert into model_has_roles values (2, 'App\\Models\\User', 1), (1, 'App\\Models\\User', 2), (1, 'App\\Models\\User', 3)");

        $pdo->exec('create table privacy_policy_versions (id integer primary key, number integer, content text, published_at text, published_by_id integer, published_by_name text, declaration text, confirmed_email text, published_ip text, withdrawn_at text, withdrawn_by_id integer, withdrawn_by_name text, withdrawal_reason text, withdrawal_declaration text, withdrawal_confirmed_email text, withdrawn_ip text, created_at text, updated_at text)');
        $pdo->exec("insert into privacy_policy_versions values (5, 1, 'Texto v1 {{fecha_vigencia}}', '2026-12-01 10:00:00', 1, 'Legacy', 'Declaro', 'legacy@example.com', '10.0.0.1', '2026-12-02 10:00:00', 2, 'Taken', 'Error en el NIT', 'Declaro retirar', 'taken@example.com', '10.0.0.2', '2026-11-30 10:00:00', '2026-12-02 10:00:00')");
        $pdo->exec("insert into privacy_policy_versions (id, content, created_at, updated_at) values (6, 'Borrador', '2026-12-03 10:00:00', '2026-12-03 10:00:00')");

        $pdo->exec('create table contact_messages (id integer primary key, nombre text, apellido text, entidad text, telefono text, email text, message text, privacy_policy_version_id integer, privacy_accepted_at text, ip_address text, user_agent text, read_at text, created_at text, updated_at text)');
        $pdo->exec("insert into contact_messages values (9, 'Ana', 'Gómez', 'Alcaldía de Cubarral', '3001234567', 'ana@example.com', 'Hola', 5, '2026-12-01 11:00:00', '10.0.0.3', 'Mozilla', null, '2026-12-01 11:00:00', '2026-12-01 11:00:00')");
    }

    /** What ideal-10.com added at 58968e1: Financiero's help, publications and API tokens. */
    private function addFinancieroTables(string $path): void
    {
        $pdo = new PDO('sqlite:'.$path);
        $pdo->exec('create table help_modules (id integer primary key, name text, financiero_module_id integer, "order" integer, created_at text, updated_at text)');
        $pdo->exec('create table help_articles (id integer primary key, help_module_id integer, title text, slug text, content text, published integer, "order" integer, created_at text, updated_at text)');
        $pdo->exec('create table publications (id integer primary key, title text, content text, image text, original_name text, link text, starts_on text, ends_on text, importance text, created_at text, updated_at text)');
        $pdo->exec('create table api_tokens (id integer primary key, name text, token_hash text, created_at text, updated_at text)');
        $pdo->exec("insert into help_modules values (4, 'Contabilidad', 1, 1, null, null)");
        $pdo->exec("insert into help_articles values (12, 4, 'Crear un comprobante', 'crear-un-comprobante', '![paso](/storage/ayuda/paso.png)', 1, 1, null, null)");
        $pdo->exec("insert into publications values (2, 'Cierre', '![paso](/storage/publicaciones/paso.png)', 'publicaciones/portadas/cierre.jpg', 'cierre.jpg', null, '2026-12-15 00:00:00', null, 'urgent', null, null)");
        $pdo->exec("insert into api_tokens values (1, 'Financiero', 'hash', null, null)");
    }
}
