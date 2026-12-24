<?php

namespace Tests\Office\Feature\Mipg\InternalAudit;

use App\Console\Commands\MigrateDfuQuality;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Mipg\InternalAudit\AuditUnit;
use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Services\Mipg\InternalAudit\AuditUnitCatalog;
use Tests\Office\Feature\Mipg\InternalAudit\Concerns\BuildsInternalAudit;
use Tests\TenantTestCase;

class AuditUnitTest extends TenantTestCase
{
    use BuildsInternalAudit;

    private const array DATA = ['kind' => 'project', 'name' => 'Acueducto', 'dependency_code' => 2, 'owner_identification' => '200', 'legal_basis' => '', 'last_audited_on' => null, 'notes' => '', 'is_active' => true];

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOfInternalAudit();
        $this->actingAsRole(RoleName::InternalAuditHead);
    }

    public function test_the_active_processes_enter_once_without_the_ones_of_the_map(): void
    {
        $this->bringFromFinanciero()->assertExitCode(MigrateDfuQuality::EXIT_WARNINGS);
        $catalog = app(AuditUnitCatalog::class);
        $this->assertSame(2, $catalog->missingProcesses());

        $this->postJson(route('office.mipg.internal_audit.units.add_processes'))->assertOk()->assertJsonPath('message', 'Procesos agregados: 2.');
        $this->postJson(route('office.mipg.internal_audit.units.add_processes'))->assertOk()->assertJsonPath('message', 'Todos los procesos activos ya están en el universo.');

        $this->assertSame([[1, 'GESTIÓN FINANCIERA'], [2, 'CONTRATACIÓN']], array_map(fn (array $unit): array => [$unit['number'], $unit['name']], $catalog->all()));
    }

    public function test_the_unit_of_a_process_follows_it(): void
    {
        $this->bringFromFinanciero()->assertExitCode(MigrateDfuQuality::EXIT_WARNINGS);
        $this->postJson(route('office.mipg.internal_audit.units.add_processes'))->assertOk();
        $unit = AuditUnit::query()->where('number', 1)->sole();

        // What the process says is not changed from here.
        $this->putJson(route('office.mipg.internal_audit.units.update', $unit), [...self::DATA, 'legal_basis' => 'Ley 1474', 'last_audited_on' => '2025-06-30'])->assertOk();
        $this->assertSame(['process', ''], [$unit->refresh()->kind->value, $unit->name]);
        $this->assertSame('Ley 1474', $unit->legal_basis);

        QualityProcess::query()->where('number', 1)->sole()->update(['name' => 'Hacienda', 'owner_name' => 'EVA RUIZ', 'is_active' => false]);
        $row = app(AuditUnitCatalog::class)->all()[0];
        $this->assertSame(['Hacienda', 'EVA RUIZ', false], [$row['name'], $row['owner_name'], $row['is_auditable']]);
    }

    public function test_other_units_are_written_by_hand(): void
    {
        $this->postJson(route('office.mipg.internal_audit.units.store'), self::DATA)->assertOk()->assertJsonPath('id', 1);
        $this->assertSame(['Acueducto', 'LUIS DIAZ'], [$this->lastAudit()['attributes']['name'], AuditUnit::sole()->owner_name]);

        $this->postJson(route('office.mipg.internal_audit.units.store'), [...self::DATA, 'name' => ' '])->assertUnprocessable()->assertJsonPath('error', 'Escriba el nombre.');
        $this->postJson(route('office.mipg.internal_audit.units.store'), [...self::DATA, 'kind' => 'process'])->assertUnprocessable();
        $this->postJson(route('office.mipg.internal_audit.units.store'), [...self::DATA, 'last_audited_on' => '2026-02-11'])->assertJsonValidationErrorFor('last_audited_on');

        // A person who left does not stop another change.
        $this->financieroGoesDown();
        $this->putJson(route('office.mipg.internal_audit.units.update', AuditUnit::sole()), [...self::DATA, 'name' => 'Alcantarillado'])->assertOk();
        $this->assertSame('LUIS DIAZ', AuditUnit::sole()->owner_name);
    }

    public function test_only_the_head_changes_the_universe(): void
    {
        $this->actingAsRole(RoleName::InternalAuditor);

        $this->get(route('office.mipg.internal_audit.units.index'))->assertOk()->assertInertia(fn ($page) => $page->component('mipg/internal-audit/units/Index'));
        $this->postJson(route('office.mipg.internal_audit.units.store'), self::DATA)->assertForbidden();
        $this->postJson(route('office.mipg.internal_audit.units.add_processes'))->assertForbidden();
    }
}
