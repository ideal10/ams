<?php

namespace Tests\Admin\Feature;

use App\Models\AdminUser;
use App\Models\Entity;
use App\Site\Models\PrivacyPolicyVersion;
use App\Site\Models\ProductModule;
use App\Site\Models\HelpArticle;
use App\Site\Models\HelpModule;
use App\Site\Models\Publication;
use App\Site\Models\Service;
use App\Site\Models\SupportPhone;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

/**
 * Sistema → Auditoría (/admin/auditoria): the central activity log, by day,
 * with who did what and the values before and after.
 */
class AuditLogTest extends TestCase
{
    use RefreshDatabase;

    private AdminUser $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = AdminUser::factory()->superAdmin()->create(['name' => 'Omar']);
        $this->actingAs($this->admin, 'admin');
        Activity::query()->delete();
    }

    /**
     * @param  array<string, mixed>  $query
     * @return list<array<string, mixed>>
     */
    private function logs(array $query = []): array
    {
        return collect($this->get(route('admin.audit-logs.index', $query))->assertOk()->viewData('page')['props']['days'])
            ->flatMap(fn (array $day) => $day['logs'])
            ->all();
    }

    public function test_the_page_needs_its_permission(): void
    {
        $this->actingAs(AdminUser::factory()->withPermissions('users.view', 'roles.view')->create(), 'admin')
            ->getJson(route('admin.audit-logs.index'))
            ->assertForbidden();

        $this->actingAs(AdminUser::factory()->withPermissions('audit-logs.view')->create(), 'admin')
            ->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('audit-logs/Index'));

        auth('admin')->logout();
        $this->get(route('admin.audit-logs.index'))->assertRedirect(route('admin.login'));
    }

    public function test_model_changes_show_who_what_and_the_values(): void
    {
        $service = Service::factory()->create(['name' => 'Contabilidad']);
        $service->update(['name' => 'Contabilidad pública']);

        [$updated, $created] = $this->logs();

        $this->assertSame('Omar', $updated['userName']);
        $this->assertSame('Editó', $updated['eventLabel']);
        $this->assertSame('Servicios', $updated['module']);
        $this->assertSame('Contabilidad pública', $updated['displayLabel']);
        $this->assertSame('Cambió: nombre', $updated['changedFields']);
        $this->assertSame([['field' => 'Nombre', 'before' => 'Contabilidad', 'after' => 'Contabilidad pública', 'long' => false, 'truncated' => false]], $updated['changes']);
        $this->assertSame('Creó', $created['eventLabel']);
    }

    public function test_deleted_records_keep_their_name(): void
    {
        $phone = SupportPhone::factory()->create(['number' => '3202497418']);
        $phone->delete();

        $deleted = $this->logs(['event' => 'deleted'])[0];
        $this->assertSame('3202497418', $deleted['displayLabel']);
        $this->assertSame('Teléfonos de contacto', $deleted['module']);
    }

    public function test_long_texts_are_marked_for_a_diff(): void
    {
        $module = ProductModule::factory()->create(['content' => "Uno\n\nDos"]);
        $module->update(['content' => "Uno\n\nTres"]);

        $content = collect($this->logs(['event' => 'updated'])[0]['changes'])->firstWhere('field', 'Contenido');
        $this->assertTrue($content['long']);
        $this->assertSame("Uno\n\nTres", $content['after']);
    }

    public function test_a_published_policy_shows_its_text_against_the_previous_version(): void
    {
        PrivacyPolicyVersion::publish(PrivacyPolicyVersion::create(['content' => "Política\n\nv1"]), $this->admin);
        PrivacyPolicyVersion::publish(PrivacyPolicyVersion::create(['content' => "Política\n\nv2"]), $this->admin);

        $published = $this->logs(['event' => 'published', 'module' => 'privacy_policy_version'])[0];

        $this->assertSame('Publicó', $published['eventLabel']);
        $this->assertSame(['field' => 'Texto (frente a la v1)', 'before' => "Política\n\nv1", 'after' => "Política\n\nv2", 'long' => true, 'truncated' => false], $published['changes'][0]);
    }

    public function test_sign_ins_carry_the_ip_and_failed_attempts_the_username(): void
    {
        $ana = AdminUser::factory()->create(['username' => 'ana', 'password' => 'clave-correcta']);
        auth('admin')->logout();

        $this->post(route('admin.login'), ['username' => 'ana', 'password' => 'mala'], ['REMOTE_ADDR' => '10.0.0.7']);
        $this->post(route('admin.login'), ['username' => 'ana', 'password' => 'clave-correcta'], ['REMOTE_ADDR' => '10.0.0.7']);

        $this->actingAs($this->admin, 'admin');
        [$login, $failed] = $this->logs();

        $this->assertSame(['login', 'Inició sesión', $ana->name, '10.0.0.7'], [$login['event'], $login['eventLabel'], $login['userName'], $login['ip']]);
        $this->assertSame(['login_failed', 'ana', 'Sin identificar'], [$failed['event'], $failed['attempted'], $failed['userName']]);
    }

    public function test_passwords_are_never_stored(): void
    {
        $this->admin->update(['password' => 'secreto-nuevo']);

        $this->assertStringNotContainsString('secreto', Activity::query()->get()->toJson());
    }

    public function test_filters_by_section_action_person_text_and_dates(): void
    {
        $other = AdminUser::factory()->superAdmin()->create(['name' => 'Ana']);
        Service::factory()->create(['name' => 'Contabilidad']);
        $this->actingAs($other, 'admin');
        Entity::factory()->create(['name' => 'Alcaldía de Cubarral']);
        SupportPhone::factory()->create(['number' => '3202497418']);
        $this->actingAs($this->admin, 'admin');

        $labels = fn (array $query): array => collect($this->logs($query))->pluck('displayLabel')->all();
        // The page filters by the user's day, which in the evening is not UTC's.
        $today = now(config('app.user_timezone'));

        $this->assertSame(['Alcaldía de Cubarral'], $labels(['module' => 'entity']));
        $this->assertSame(['3202497418', 'Alcaldía de Cubarral'], $labels(['user' => $other->id]));
        $this->assertSame(['Contabilidad'], $labels(['q' => 'Contab']));
        $this->assertSame(['3202497418', 'Alcaldía de Cubarral', 'Contabilidad', 'Ana'], $labels(['event' => 'created', 'from' => $today->toDateString(), 'to' => $today->toDateString()]));
        $this->assertSame([], $labels(['from' => $today->clone()->addDay()->toDateString()]));

        $this->get(route('admin.audit-logs.index', ['user' => $other->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('hasFilters', true)
                ->where('users', fn ($users) => collect($users)->pluck('name')->all() === ['Ana', 'Omar'])
            );

        $this->get(route('admin.audit-logs.index', ['event' => 'nope']))->assertSessionHasErrors('event');
        $this->get(route('admin.audit-logs.index', ['module' => 'App\\Models\\Entity']))->assertSessionHasErrors('module');
    }

    public function test_entries_are_grouped_by_local_day(): void
    {
        // 02:00 UTC on the 15th is still the 14th in Bogotá.
        $this->travelTo(Carbon::parse('2036-06-15 02:00:00', 'UTC'));
        Service::factory()->create(['name' => 'Anteayer']);
        $this->travelTo(Carbon::parse('2036-06-15 20:00:00', 'UTC'));
        Service::factory()->create(['name' => 'Ayer']);
        $this->travelTo(Carbon::parse('2036-06-16 15:00:00', 'UTC'));
        Service::factory()->create(['name' => 'Hoy']);

        $this->get(route('admin.audit-logs.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->where('days.0.label', 'Hoy')
                ->where('days.0.logs.0.time', '10:00')
                ->where('days.1.label', 'Ayer')
                ->where('days.2.label', 'Sábado 14 de junio de 2036')
                ->where('days.2.logs.0.displayLabel', 'Anteayer')
            );
    }

    public function test_forty_entries_per_page_with_pagination_links(): void
    {
        Service::factory()->count(41)->create();

        $first = $this->get(route('admin.audit-logs.index'));
        $first->assertInertia(fn (Assert $page) => $page
            ->where('total', '41 registros')
            ->where('pagination', fn (?string $html) => str_contains((string) $html, 'page=2'))
        );
        $this->assertCount(40, $this->pageLogs($first));
        $this->assertCount(1, $this->pageLogs($this->get(route('admin.audit-logs.index', ['page' => 2]))));
    }

    public function test_reorders_read_as_one_section_entry(): void
    {
        [$a, $b] = SupportPhone::factory()->count(2)->create()->all();
        Activity::query()->delete();

        $this->post(route('admin.support-phones.reorder'), ['ids' => [$b->id, $a->id]]);

        $this->assertSame([['Reordenó', 'Teléfonos de contacto', 'Orden manual']], collect($this->logs())->map(fn (array $log) => [$log['eventLabel'], $log['module'], $log['displayLabel']])->all());
    }

    public function test_empty_log(): void
    {
        $this->get(route('admin.audit-logs.index'))
            ->assertInertia(fn (Assert $page) => $page->where('isEmpty', true)->where('pagination', null)->where('hasFilters', false));
    }

    /**
     * @return list<array<string, mixed>>
     */
    private function pageLogs(TestResponse $response): array
    {
        return collect($response->viewData('page')['props']['days'])->flatMap(fn (array $day) => $day['logs'])->all();
    }

    public function test_help_and_publications_show_names_instead_of_ids_and_codes(): void
    {
        $module = HelpModule::factory()->create(['name' => 'Ayuda contable', 'financiero_module_id' => 1]);
        HelpArticle::factory()->create(['help_module_id' => $module->id, 'published' => true]);
        Publication::factory()->create(['importance' => 'urgent', 'starts_on' => '2026-12-15']);

        [$publication, $article, $help] = array_map(fn (array $log): array => array_column($log['changes'], 'after', 'field'), $this->logs());

        $this->assertSame(['Urgente', '15/12/2026'], [$publication['Importancia'], $publication['Publicación']]);
        $this->assertSame(['Ayuda contable', 'Sí'], [$article['Módulo'], $article['Publicado']]);
        $this->assertSame('Contabilidad', $help['Módulo de financiero']);
    }
}
