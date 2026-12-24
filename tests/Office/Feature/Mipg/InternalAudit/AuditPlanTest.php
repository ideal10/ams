<?php

namespace Tests\Office\Feature\Mipg\InternalAudit;

use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Mipg\InternalAudit\AuditPlan;
use App\Office\Models\Mipg\InternalAudit\AuditPlanActivity;
use App\Office\Models\Mipg\InternalAudit\AuditUnit;
use App\Office\Services\Mipg\InternalAudit\AuditPlanCatalog;
use App\Office\Services\Mipg\InternalAudit\AuditPlanWriter;
use App\Office\Services\Mipg\InternalAudit\PlanDefaults;
use App\Office\Services\Mipg\InternalAudit\PlanSpreadsheet;
use Illuminate\Testing\TestResponse;
use Tests\Office\Feature\Mipg\InternalAudit\Concerns\BuildsInternalAudit;
use Tests\TenantTestCase;

class AuditPlanTest extends TenantTestCase
{
    use BuildsInternalAudit;

    private const array CRITERIA = [['key' => 'c1', 'name' => 'Riesgo', 'weight' => 70], ['key' => 'c2', 'name' => 'Presupuesto', 'weight' => 30]];

    private AuditUnit $unit;

    private AuditPlan $plan;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOfInternalAudit();
        $this->actingAsRole(RoleName::InternalAuditHead);
        $this->unit = $this->unit();
        $this->plan = app(AuditPlanWriter::class)->create(2026)->refresh();
    }

    public function test_a_plan_starts_with_the_guide_and_then_with_the_last_one(): void
    {
        $this->assertSame([PlanDefaults::CRITERIA, 100], [$this->plan->criteria, array_sum(array_column($this->plan->criteria, 'weight'))]);
        $this->assertSame(PlanDefaults::businessDays(2026), $this->plan->business_days);

        $this->prioritize(self::CRITERIA)->assertOk();
        $this->postJson(route('office.mipg.internal_audit.plans.store'), ['year' => 2027])->assertOk();
        $this->assertSame(self::CRITERIA, AuditPlan::query()->where('year', 2027)->sole()->criteria);
        $this->postJson(route('office.mipg.internal_audit.plans.store'), ['year' => 2027])->assertUnprocessable()->assertJsonPath('error', 'Ya hay un plan de la vigencia 2027.');
    }

    public function test_the_criticality_is_the_weighted_rating(): void
    {
        $ordered = $this->unit('Caja menor', ['legal_basis' => 'Decreto 1068']);

        $this->prioritize(self::CRITERIA, [$this->unit->id => ['c1' => 5, 'c2' => 2]])->assertOk();

        $ratings = array_column($this->detail()['ratings'], null, 'unit_id');
        $this->assertSame(['4.10', 'Extrema', 1, true], [$ratings[$this->unit->id]['criticality'], $ratings[$this->unit->id]['level_label'], $ratings[$this->unit->id]['years'], $ratings[$this->unit->id]['is_due']]);
        // Not rated, but a rule orders it: it goes first.
        $this->assertSame([null, true], [$ratings[$ordered->id]['criticality'], $ratings[$ordered->id]['is_due']]);
        $this->assertSame($ordered->id, $this->detail()['ratings'][0]['unit_id']);
        $this->assertSame(['Tesorería' => '4.10'], $this->lastAudit()['attributes']['ratings']);
    }

    public function test_a_unit_is_due_by_its_criticality_and_its_last_audit(): void
    {
        $this->unit->update(['last_audited_on' => '2024-05-01']);

        // Media: every three years.
        $this->prioritize(self::CRITERIA, [$this->unit->id => ['c1' => 2, 'c2' => 2]])->assertOk();
        $this->assertFalse($this->detail()['ratings'][0]['is_due']);
        // Alta: every two.
        $this->prioritize(self::CRITERIA, [$this->unit->id => ['c1' => 3, 'c2' => 3]])->assertOk();
        $this->assertTrue($this->detail()['ratings'][0]['is_due']);
    }

    public function test_the_weights_sum_a_hundred_and_the_ratings_go_from_one_to_five(): void
    {
        $this->prioritize([['key' => 'c1', 'name' => 'Riesgo', 'weight' => 90]])->assertUnprocessable()->assertJsonPath('error', 'Los pesos de los criterios deben sumar 100 %.');
        $this->prioritize([['key' => 'c1', 'name' => 'A', 'weight' => 50], ['key' => 'c1', 'name' => 'B', 'weight' => 50]])->assertUnprocessable();
        $this->prioritize(self::CRITERIA, [$this->unit->id => ['c1' => 6]])->assertUnprocessable();
        $this->assertSame(PlanDefaults::CRITERIA, $this->plan->refresh()->criteria);
    }

    public function test_the_capacity_counts_only_the_audits_against_the_available_days(): void
    {
        $this->activity(['auditor_days' => 30])->assertOk();
        $this->activity(['kind' => 'legal_report', 'unit' => null, 'name' => 'Austeridad', 'auditor_days' => 15])->assertOk();
        $this->capacity(2, 100, ['vacations' => 20, 'other' => 5, 'unknown' => 50])->assertOk();

        $this->assertSame(['total' => 200, 'deducted' => 50, 'available' => 150, 'needed' => 30, 'balance' => 120], $this->detail()['capacity']);
        $this->assertSame(array_keys(PlanDefaults::DEDUCTIONS), array_keys($this->plan->refresh()->deductions));
    }

    public function test_an_activity_has_its_unit_and_its_dates(): void
    {
        $this->activity(['unit' => null, 'name' => 'Auditoría'])->assertUnprocessable()->assertJsonPath('error', 'Escoja la unidad que se va a auditar.');
        $this->activity(['starts_on' => '2027-01-01', 'ends_on' => '2027-02-01'])->assertUnprocessable();
        $this->activity(['ends_on' => '2026-02-28'])->assertUnprocessable();
        $this->activity()->assertOk();
        $this->assertSame('Auditoría a Tesorería', AuditPlanActivity::sole()->name);

        $this->unit->update(['is_active' => false]);
        $this->activity()->assertUnprocessable()->assertJsonPath('error', 'Esa unidad no existe o está inactiva.');
    }

    public function test_it_is_approved_with_activities_and_the_deficit_explained(): void
    {
        $this->approve()->assertUnprocessable()->assertJsonPath('error', 'El plan no tiene actividades.');
        $this->activity(['auditor_days' => 80])->assertOk();
        $this->capacity(1, 100, ['vacations' => 50])->assertOk();
        $this->approve()->assertUnprocessable()->assertJsonPath('error', fn (string $error): bool => str_starts_with($error, 'Los días no alcanzan'));
        $this->capacity(1, 100, ['vacations' => 50], 'No se audita Almacén')->assertOk();
        $this->approve('2026-02-11')->assertUnprocessable();
        $this->approve()->assertOk();

        $warnings = implode(' ', $this->detail()['warnings']);
        $this->assertStringContainsString('después del 31 de enero', $warnings);
        $this->assertStringContainsString('Faltan 30 días', $warnings);
    }

    public function test_an_approved_plan_keeps_its_units_and_its_priorities(): void
    {
        $this->prioritize(self::CRITERIA, [$this->unit->id => ['c1' => 5, 'c2' => 5]])->assertOk();
        $this->activity()->assertOk();
        $this->approve()->assertOk();

        $this->unit->update(['name' => 'Otra']);
        $this->unit('Nueva');
        $this->assertSame(['Tesorería'], array_column($this->detail()['ratings'], 'name'));

        $this->prioritize(self::CRITERIA)->assertUnprocessable();
        $this->capacity(1, 100, [])->assertUnprocessable();
        $this->approve()->assertUnprocessable();
    }

    public function test_a_change_of_an_approved_plan_says_why_and_waits_for_the_committee(): void
    {
        $this->activity()->assertOk();
        $this->approve()->assertOk();
        $activity = AuditPlanActivity::sole();
        $url = route('office.mipg.internal_audit.plans.update_activity', [$this->plan, $activity]);

        $this->putJson($url, self::activityData(['unit' => $this->unit->number, 'ends_on' => '2026-06-30']))->assertUnprocessable()->assertJsonPath('error', 'El plan ya se aprobó: escriba el motivo del cambio.');
        $this->putJson($url, self::activityData(['unit' => $this->unit->number, 'ends_on' => '2026-06-30', 'reason' => 'Cruce de fechas']))->assertOk();
        $this->activity(['kind' => 'follow_up', 'reason' => 'Denuncia'])->assertOk();
        $this->assertSame(2, $this->detail()['pending_changes']);

        $changes = route('office.mipg.internal_audit.plans.approve_changes', $this->plan);
        $this->postJson($changes, ['record' => '4', 'date' => '2026-02-01'])->assertUnprocessable();
        $this->postJson($changes, ['record' => '4', 'date' => '2026-02-10'])->assertOk();
        $this->assertSame([0, '4'], [$this->detail()['pending_changes'], $activity->refresh()->change_record]);
        $this->postJson($changes, ['record' => '5', 'date' => '2026-02-10'])->assertUnprocessable();
    }

    public function test_an_activity_is_deleted_from_a_draft_and_cancelled_afterwards(): void
    {
        $this->activity()->assertOk();
        $this->activity(['kind' => 'follow_up'])->assertOk();
        [$first, $second] = AuditPlanActivity::query()->orderBy('number')->get()->all();
        $remove = fn (AuditPlanActivity $activity, string $reason = ''): TestResponse => $this->postJson(route('office.mipg.internal_audit.plans.remove_activity', [$this->plan, $activity]), ['reason' => $reason]);

        $remove($first)->assertOk();
        $this->assertModelMissing($first);

        $this->approve()->assertOk();
        $remove($second)->assertUnprocessable();
        $remove($second, 'Ya no aplica')->assertOk();
        $this->assertSame('cancelled', $this->detail()['activities'][0]['state']);
        $remove($second, 'Otra vez')->assertUnprocessable();
    }

    public function test_what_is_not_an_audit_is_finished_in_the_plan(): void
    {
        $this->activity(['kind' => 'follow_up', 'starts_on' => '2026-02-01'])->assertOk();
        $this->activity()->assertOk();
        [$followUp, $audit] = AuditPlanActivity::query()->orderBy('number')->get()->all();
        $finish = fn (AuditPlanActivity $activity, string $day = '2026-02-09'): TestResponse => $this->postJson(route('office.mipg.internal_audit.plans.finish_activity', [$this->plan, $activity]), ['date' => $day, 'result' => 'Informe 3']);

        $finish($followUp)->assertUnprocessable();
        $this->approve()->assertOk();
        $finish($followUp, '2026-02-11')->assertUnprocessable();
        $finish($audit)->assertUnprocessable()->assertJsonPath('error', 'Una auditoría se cumple con su informe, en Auditorías.');
        $finish($followUp)->assertOk();
        $this->assertSame('done', array_column($this->detail()['activities'], 'state', 'number')[1]);
    }

    public function test_an_activity_of_another_plan_is_not_touched(): void
    {
        $this->activity()->assertOk();
        $other = app(AuditPlanWriter::class)->create(2027);

        $this->postJson(route('office.mipg.internal_audit.plans.remove_activity', [$other, AuditPlanActivity::sole()]))->assertNotFound();
        $this->assertSame(1, AuditPlanActivity::count());
    }

    public function test_it_is_printed_and_exported(): void
    {
        $this->activity(['name' => '=1+1'])->assertOk();
        $this->prioritize(self::CRITERIA, [$this->unit->id => ['c1' => 5, 'c2' => 5]])->assertOk();

        $this->assertStringStartsWith('%PDF', $this->get(route('office.mipg.internal_audit.plans.pdf', $this->plan))->assertOk()->getContent());
        $this->get(route('office.mipg.internal_audit.plans.excel', $this->plan))->assertOk();
        $book = PlanSpreadsheet::build($this->detail());
        $this->assertSame('=1+1', $book->getSheet(0)->getCell([3, 7])->getCalculatedValue());
        $this->assertSame(['Tesorería', 5, 5, 5.0, 'Extrema'], array_map(fn (int $column): mixed => $book->getSheet(1)->getCell([$column, 7])->getValue(), range(2, 6)));
    }

    public function test_an_auditor_reads_it_and_changes_nothing(): void
    {
        $this->actingAsRole(RoleName::InternalAuditor);

        $this->get(route('office.mipg.internal_audit.plans.show', $this->plan))->assertOk()->assertInertia(fn ($page) => $page->component('mipg/internal-audit/plans/Show')->where('plan.year', 2026));
        $this->activity()->assertForbidden();
        $this->approve()->assertForbidden();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function activityData(array $changes = []): array
    {
        return ['kind' => 'audit', 'unit' => null, 'name' => '', 'responsible' => 'EVA', 'starts_on' => '2026-03-01', 'ends_on' => '2026-03-31', 'auditor_days' => 10, 'reason' => '', ...$changes];
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function activity(array $changes = []): TestResponse
    {
        return $this->postJson(route('office.mipg.internal_audit.plans.store_activity', $this->plan), self::activityData(['unit' => $this->unit->number, ...$changes]));
    }

    /**
     * @param  list<array<string, mixed>>  $criteria
     * @param  array<string, array<string, int>>  $scores
     */
    private function prioritize(array $criteria, array $scores = []): TestResponse
    {
        return $this->putJson(route('office.mipg.internal_audit.plans.prioritize', $this->plan), ['criteria' => $criteria, 'scores' => $scores]);
    }

    /**
     * @param  array<string, int>  $deductions
     */
    private function capacity(int $auditors, int $days, array $deductions, string $note = ''): TestResponse
    {
        return $this->putJson(route('office.mipg.internal_audit.plans.capacity', $this->plan), ['auditors' => $auditors, 'business_days' => $days, 'deductions' => $deductions ?: ['other' => 0], 'deficit_note' => $note]);
    }

    private function approve(string $day = '2026-02-10'): TestResponse
    {
        return $this->postJson(route('office.mipg.internal_audit.plans.approve', $this->plan), ['record' => '1', 'date' => $day]);
    }

    /**
     * @return array<string, mixed>
     */
    private function detail(): array
    {
        return app(AuditPlanCatalog::class)->detail($this->plan->fresh());
    }
}
