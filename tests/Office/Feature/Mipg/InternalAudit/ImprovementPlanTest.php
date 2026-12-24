<?php

namespace Tests\Office\Feature\Mipg\InternalAudit;

use App\Office\Enums\Authorization\RoleName;
use App\Office\Enums\Mipg\InternalAudit\ActionStatus;
use App\Office\Enums\Mipg\InternalAudit\ImprovementPlanStatus;
use App\Office\Models\Mipg\InternalAudit\ImprovementAction;
use App\Office\Models\Mipg\InternalAudit\ImprovementPlan;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\InternalAudit\ImprovementRules;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Office\Feature\Mipg\InternalAudit\Concerns\BuildsInternalAudit;
use Tests\TenantTestCase;

class ImprovementPlanTest extends TenantTestCase
{
    use BuildsInternalAudit;

    private OfficeUser $head;

    private OfficeUser $auditor;

    private OfficeUser $auditee;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->startOfInternalAudit();
        $this->auditor = $this->actingAsRole(RoleName::InternalAuditor, '300');
        $this->auditee = $this->actingAsRole(RoleName::Auditee, '200');
        $this->head = $this->actingAsRole(RoleName::InternalAuditHead, '100');
    }

    #[TestWith([100, true, false, 100, ActionStatus::Effective])]
    #[TestWith([100, false, false, 75, ActionStatus::EffectiveLate])]
    #[TestWith([100, true, true, 50, ActionStatus::Ineffective])]
    #[TestWith([60, true, false, 90, ActionStatus::Ineffective])]
    public function test_the_effectiveness_weighs_the_goal_the_term_and_the_recurrence(int $goal, bool $isOnTime, bool $isRecurrent, int $expected, ActionStatus $status): void
    {
        $this->assertSame([$expected, $status], [ImprovementRules::effectiveness($goal, $isOnTime, $isRecurrent), ImprovementRules::status($goal, $isOnTime, $isRecurrent)]);
    }

    public function test_the_audited_picks_who_is_responsible_among_the_employees(): void
    {
        $this->actingAs($this->auditee, 'office')->getJson(route('office.mipg.internal_audit.my_plans.employees'))->assertOk()->assertJsonStructure(['people' => [['identification_number', 'name']]]);
    }

    public function test_the_unit_formulates_the_committee_approves_and_internal_control_verifies(): void
    {
        $audit = $this->auditWithFinding($this->head, $this->auditor, $this->auditee);
        $this->actingAs($this->auditee, 'office');
        $this->postJson(route('office.mipg.internal_audit.my_audits.open_plan', $audit))->assertOk()->assertJsonPath('id', 'PM-2026-001');
        $this->postJson(route('office.mipg.internal_audit.my_audits.open_plan', $audit))->assertUnprocessable();
        $plan = ImprovementPlan::sole();

        $this->mine($plan, 'submit')->assertUnprocessable();
        $this->mine($plan, 'store_action', self::action(['finding' => null]))->assertUnprocessable()->assertJsonPath('error', 'Diga a qué hallazgo responde la acción.');
        $finding = $audit->findings()->sole();
        $this->mine($plan, 'store_action', self::action(['finding' => $finding->id, 'ends_on' => '2027-06-30']))->assertUnprocessable()->assertJsonPath('error', 'La acción dura más de 52 semanas: justifique el plazo.');
        $this->mine($plan, 'store_action', self::action(['finding' => $finding->id]))->assertOk();
        $this->mine($plan, 'submit')->assertOk();
        $this->mine($plan, 'submit')->assertUnprocessable()->assertJsonPath('error', 'El plan ya no lo permite: está por aprobar.');

        // Internal control neither writes it nor approves it without its opinion.
        $this->actingAs($this->head, 'office');
        $this->staff($plan, 'store_action', self::action(['finding' => $finding->id]))->assertUnprocessable();
        $approval = ['record' => '3', 'date' => '2026-02-10'];
        $this->staff($plan, 'approve', $approval)->assertUnprocessable()->assertJsonPath('error', 'Falta el concepto de Control Interno.');
        $this->staff($plan, 'opinion', ['opinion' => 'Ataca la causa'])->assertOk();
        $this->actingAs($this->auditor, 'office')->staff($plan, 'approve', $approval)->assertForbidden();
        $this->actingAs($this->head, 'office')->staff($plan, 'approve', $approval)->assertOk();
        $this->postJson(route('office.mipg.internal_audit.audits.decide_finding', ['audit' => $audit, 'finding' => $finding]), ['is_confirmed' => false, 'reason' => 'x'])->assertUnprocessable();
        $this->postJson(route('office.mipg.internal_audit.audits.annul', $audit), ['reason' => 'x'])->assertUnprocessable();

        $action = ['action' => ImprovementAction::sole()->id];
        $this->actingAs($this->auditee, 'office');
        $this->mine($plan, 'report', ['date' => '2026-02-10', 'percent' => 50, 'description' => 'Se nombró al responsable'], $action)->assertOk();
        $this->mine($plan, 'report', ['date' => '2026-02-10', 'percent' => 100, 'description' => 'Listo'], $action)->assertUnprocessable()->assertJsonPath('error', 'Agregue la evidencia para reportarla como cumplida.');
        $this->mine($plan, 'report', ['date' => '2026-02-10', 'percent' => 100, 'description' => 'Listo', 'files' => [UploadedFile::fake()->createWithContent('Conciliaciones.pdf', "%PDF-1.4\n%%EOF")]], $action)->assertOk();
        $this->assertSame(ActionStatus::Reported, ImprovementAction::sole()->status);
        $document = ['plan' => $plan, 'document' => ImprovementAction::sole()->progress()->where('percent', 100)->firstOrFail()->documents()->sole()->id];
        $this->get(route('office.mipg.internal_audit.my_plans.document', $document))->assertOk();

        $this->actingAs($this->auditor, 'office');
        $this->staff($plan, 'return_action', ['reason' => 'Falta febrero'], $action)->assertOk();
        ImprovementAction::sole()->update(['status' => ActionStatus::Reported]);
        $this->staff($plan, 'verify', ['done_on' => '2026-02-09', 'goal_percent' => 100, 'is_recurrent' => false, 'verification' => 'Se repitió la prueba'], $action)->assertOk();
        $this->assertSame([ActionStatus::Effective, 100, ImprovementPlanStatus::Closed], [ImprovementAction::sole()->status, ImprovementAction::sole()->effectiveness, $plan->refresh()->status]);
    }

    public function test_who_is_audited_does_not_see_the_plans_of_others(): void
    {
        $plan = $this->external(['responsible' => '300']);
        $this->actingAs($this->auditee, 'office');
        $this->get(route('office.mipg.internal_audit.my_plans.show', $plan))->assertNotFound();
        $this->get(route('office.mipg.internal_audit.improvement_plans.show', $plan))->assertForbidden();
        $this->assertCount(0, $this->get(route('office.mipg.internal_audit.my_audits.index'))->inertiaProps('plans'));

        // Who carries out an action sees the plan once it is approved.
        $this->actingAs($this->head, 'office')->staff($plan, 'store_action', self::action())->assertOk();
        $this->actingAs($this->auditee, 'office')->get(route('office.mipg.internal_audit.my_plans.show', $plan))->assertNotFound();
        $plan->update(['status' => ImprovementPlanStatus::Approved]);
        $this->get(route('office.mipg.internal_audit.my_plans.show', $plan))->assertOk()->assertInertia(fn ($page) => $page->component('mipg/internal-audit/improvement-plans/Show')->where('plan.actions.0.can_execute', true)->where('isMine', true));
    }

    public function test_an_action_changes_only_once_and_in_time(): void
    {
        $plan = $this->external();
        $this->staff($plan, 'store_action', self::action())->assertOk();
        $plan->update(['status' => ImprovementPlanStatus::Approved]);
        $row = ImprovementAction::sole();
        $action = ['action' => $row->id];
        $change = fn (string $day): TestResponse => $this->actingAs($this->auditee, 'office')->mine($plan, 'request_change', ['ends_on' => $day, 'reason' => 'Falta contratar'], $action);

        // Formulated on 2026-02-01: up to 18 months.
        $change('2027-08-02')->assertUnprocessable()->assertJsonPath('error', 'La nueva fecha debe ser futura y no pasar del 01/08/2027, 18 meses desde que se formuló el plan.');
        $change('2026-12-31')->assertOk();
        $change('2027-01-31')->assertUnprocessable();
        $this->assertSame('2026-06-30', $row->refresh()->ends_on->toDateString());
        $this->actingAs($this->head, 'office')->staff($plan, 'decide_change', ['is_approved' => true, 'record' => '4'], $action)->assertOk();
        $this->assertSame(['2026-12-31', '2026-06-30'], [$row->refresh()->ends_on->toDateString(), $row->original_ends_on->toDateString()]);
        $change('2027-01-31')->assertUnprocessable()->assertJsonPath('error', 'La acción solo se modifica una vez.');

        $row->update(['change_status' => '', 'ends_on' => '2026-03-20']);
        $change('2026-12-31')->assertUnprocessable()->assertJsonPath('error', fn (string $error): bool => str_contains($error, '30 días hábiles'));
    }

    public function test_the_alerts_and_the_filters(): void
    {
        $plan = $this->external();

        foreach (['2026-02-05', '2026-02-28', '2026-03-31'] as $day) {
            $this->staff($plan, 'store_action', self::action(['ends_on' => $day]))->assertOk();
        }

        $index = fn (array $filters = []): TestResponse => $this->get(route('office.mipg.internal_audit.improvement_plans.index', $filters))->assertOk();
        $this->assertSame(0, $index()->inertiaProps('alerts.overdue'), 'A plan that is not approved warns of nothing.');
        $plan->update(['status' => ImprovementPlanStatus::Approved]);
        $this->assertEquals(['overdue' => 1, 'this_month' => 1, 'next_month' => 1, 'to_verify' => 0, 'ineffective' => 0], $index()->inertiaProps('alerts'));
        $this->assertCount(1, $index(['alert' => 'overdue', 'source' => 'comptroller', 'search' => 'tesor'])->inertiaProps('plans'));
        $this->assertCount(0, $index(['alert' => 'ineffective'])->inertiaProps('plans'));
        $this->assertStringStartsWith('PK', $this->get(route('office.mipg.internal_audit.improvement_plans.excel'))->assertOk()->streamedContent());
        $this->assertStringStartsWith('%PDF', $this->get(route('office.mipg.internal_audit.improvement_plans.pdf', $plan))->assertOk()->getContent());
    }

    public function test_the_plan_of_an_audit_waits_for_its_findings(): void
    {
        $audit = $this->auditInExecution($this->head, [$this->auditor], $this->auditee);
        $this->actingAs($this->auditee, 'office')->postJson(route('office.mipg.internal_audit.my_audits.open_plan', $audit))->assertUnprocessable();
        $this->actingAs($this->head, 'office')->postJson(route('office.mipg.internal_audit.improvement_plans.store'), self::header(['source' => 'internal_audit']))->assertUnprocessable();
        $this->assertSame(0, InternalAudit::query()->has('improvementPlan')->count());
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    private function external(array $changes = []): ImprovementPlan
    {
        $this->actingAs($this->head, 'office')->postJson(route('office.mipg.internal_audit.improvement_plans.store'), self::header($changes))->assertOk();

        return ImprovementPlan::sole();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function header(array $changes = []): array
    {
        return ['source' => 'comptroller', 'source_reference' => 'Informe 12', 'unit_name' => 'Tesorería', 'responsible' => '200', 'delegate' => '', 'formulated_on' => '2026-02-01', ...$changes];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function action(array $changes = []): array
    {
        return [
            'finding' => null, 'finding_code' => 'A1', 'finding_description' => 'Recaudos sin consignar', 'risk' => '', 'cause' => 'Nadie concilia', 'kind' => 'corrective', 'action' => 'Conciliar', 'goal' => '12 conciliaciones',
            'indicator' => 'Conciliaciones hechas / 12', 'responsible' => '200', 'starts_on' => '2026-02-01', 'ends_on' => '2026-06-30', 'long_term_reason' => '', ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $parameters
     */
    private function mine(ImprovementPlan $plan, string $route, array $data = [], array $parameters = []): TestResponse
    {
        return $this->post(route('office.mipg.internal_audit.my_plans.'.$route, ['plan' => $plan, ...$parameters]), $data, ['Accept' => 'application/json']);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $parameters
     */
    private function staff(ImprovementPlan $plan, string $route, array $data = [], array $parameters = []): TestResponse
    {
        return $this->postJson(route('office.mipg.internal_audit.improvement_plans.'.$route, ['plan' => $plan, ...$parameters]), $data);
    }
}
