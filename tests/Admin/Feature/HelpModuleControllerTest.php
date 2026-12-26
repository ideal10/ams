<?php

namespace Tests\Admin\Feature;

use App\AdminPermissions;
use App\Models\AdminUser;
use App\Site\Models\HelpModule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Activitylog\Models\Activity;
use Tests\TestCase;

class HelpModuleControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_admin_lists_the_modules_in_order_with_their_article_count(): void
    {
        $tesoreria = HelpModule::create(['name' => 'Tesorería', 'financiero_module_id' => 4]);
        $contabilidad = HelpModule::create(['name' => 'Contabilidad', 'financiero_module_id' => 1]);
        $contabilidad->articles()->create(['title' => 'Crear un comprobante']);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')->get(route('admin.help-modules.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('help-modules/Index')
                ->where('modules.0.id', $tesoreria->id)
                ->where('modules.0.articlesCount', 0)
                ->where('modules.0.financieroModule', 'Tesorería')
                ->where('modules.1.name', 'Contabilidad')
                ->where('modules.1.financieroModule', 'Contabilidad')
                ->where('modules.1.articlesCount', 1)
            );
    }

    public function test_admin_creates_and_updates_a_module_and_both_are_audited(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin');

        $this->post(route('admin.help-modules.store'), ['name' => 'Presupuesto', 'financiero_module_id' => 11])
            ->assertRedirect(route('admin.help-modules.show', HelpModule::sole()));
        $module = HelpModule::sole();
        $this->assertSame(11, $module->financiero_module_id);

        $this->put(route('admin.help-modules.update', $module), ['name' => 'Presupuesto CCPET', 'financiero_module_id' => null])
            ->assertSessionHasNoErrors();
        $this->assertNull($module->fresh()->financiero_module_id);

        $logs = Activity::where('subject_type', 'help_module')->orderBy('id')->get();
        $this->assertSame(['created', 'updated'], $logs->pluck('event')->all());
        $this->assertSame(['Presupuesto', 'Presupuesto CCPET'], [$logs[1]->attribute_changes['old']['name'], $logs[1]->attribute_changes['attributes']['name']]);
    }

    public function test_two_modules_cannot_share_a_financiero_module(): void
    {
        HelpModule::create(['name' => 'Contabilidad', 'financiero_module_id' => 1]);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.help-modules.store'), ['name' => 'Otra', 'financiero_module_id' => 1])
            ->assertSessionHasErrors(['financiero_module_id' => 'Otro módulo de ayuda ya corresponde a ese módulo de financiero.']);
    }

    public function test_the_form_offers_financieros_modules_by_name(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')->get(route('admin.help-modules.create'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page
                ->component('help-modules/Form')
                ->where('module', null)
                ->where('financieroModules.0', ['id' => 6, 'name' => 'Activos fijos'])
                ->where('financieroModules', fn ($options) => collect($options)->contains(['id' => 4, 'name' => 'Tesorería']))
            );
    }

    public function test_only_financieros_modules_can_be_chosen(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.help-modules.store'), ['name' => 'Presupuesto', 'financiero_module_id' => 3])
            ->assertSessionHasErrors(['financiero_module_id' => 'Elige uno de los módulos de financiero.']);
    }

    public function test_the_audit_log_names_the_financiero_module(): void
    {
        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.help-modules.store'), ['name' => 'Tesorería', 'financiero_module_id' => 4]);

        $this->get(route('admin.audit-logs.index'))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('days.0.logs.0.changes', fn ($changes) => collect($changes)->contains(fn ($change) => $change['field'] === 'Módulo de financiero' && $change['after'] === 'Tesorería')));
    }

    public function test_a_module_keeps_its_own_financiero_module_when_updated(): void
    {
        $module = HelpModule::create(['name' => 'Contabilidad', 'financiero_module_id' => 1]);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->put(route('admin.help-modules.update', $module), ['name' => 'Contabilidad pública', 'financiero_module_id' => 1])
            ->assertSessionHasNoErrors();
    }

    public function test_a_module_with_articles_cannot_be_deleted(): void
    {
        $module = HelpModule::create(['name' => 'Contabilidad']);
        $module->articles()->create(['title' => 'Crear un comprobante']);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->delete(route('admin.help-modules.destroy', $module))
            ->assertSessionHas('admin.status', 'No se puede eliminar un módulo que tiene artículos. Muévelos a otro módulo o elimínalos primero.');

        $this->assertModelExists($module);
    }

    public function test_an_empty_module_is_deleted(): void
    {
        $module = HelpModule::create(['name' => 'Contabilidad']);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->delete(route('admin.help-modules.destroy', $module))
            ->assertSessionHas('admin.status', 'Módulo de ayuda eliminado.');

        $this->assertModelMissing($module);
    }

    public function test_modules_are_reordered_with_the_arrows(): void
    {
        $first = HelpModule::create(['name' => 'Uno']);
        $second = HelpModule::create(['name' => 'Dos']);

        $this->actingAs(AdminUser::factory()->superAdmin()->create(), 'admin')
            ->post(route('admin.help-modules.reorder'), ['ids' => [$second->id, $first->id]]);

        $this->assertSame(['Dos', 'Uno'], HelpModule::ordered()->pluck('name')->all());
    }

    public function test_a_view_only_role_lists_but_cannot_change_modules(): void
    {
        $module = HelpModule::create(['name' => 'Contabilidad']);
        $this->actingAs(AdminUser::factory()->withPermissions('help.view')->create(), 'admin');

        $this->get(route('admin.help-modules.index'))->assertOk();
        $this->get(route('admin.help-modules.show', $module))->assertOk();
        $this->get(route('admin.help-modules.create'))->assertForbidden();
        $this->put(route('admin.help-modules.update', $module), ['name' => 'Otro'])->assertForbidden();
        $this->delete(route('admin.help-modules.destroy', $module))->assertForbidden();
        $this->post(route('admin.help-modules.reorder'), ['ids' => [$module->id]])->assertForbidden();
    }

    public function test_the_sidebar_has_one_help_section_and_the_matrix_one_help_row(): void
    {
        $this->actingAs(AdminUser::factory()->withPermissions('help.view')->create(), 'admin')
            ->get(route('admin.help-modules.index'))
            ->assertInertia(fn (Assert $page) => $page
                ->has('adminNav.groups', 1)
                ->where('adminNav.groups.0.label', 'Financiero')
                ->has('adminNav.groups.0.items', 1)
                ->where('adminNav.groups.0.items.0.label', 'Ayuda')
            );

        $this->assertSame(['help.view', 'help.create', 'help.update', 'help.delete'], array_values(array_filter(AdminPermissions::all(), fn (string $name) => str_starts_with($name, 'help'))));
    }
}
