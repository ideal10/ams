<?php

namespace Tests\Office\Feature\Mipg\InternalAudit;

use App\Office\Enums\Authorization\RoleName;
use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\ImprovementPlanStatus;
use App\Office\Models\Mipg\InternalAudit\AuditReport;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\InternalAudit\AuditReportContent;
use App\Office\Services\Mipg\InternalAudit\ImprovementPlanWriter;
use Illuminate\Testing\TestResponse;
use Tests\Office\Feature\Mipg\InternalAudit\Concerns\BuildsInternalAudit;
use Tests\TenantTestCase;

class AuditReportTest extends TenantTestCase
{
    use BuildsInternalAudit;

    private OfficeUser $head;

    private OfficeUser $auditor;

    private OfficeUser $auditee;

    private InternalAudit $audit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOfInternalAudit();
        $this->auditor = $this->actingAsRole(RoleName::InternalAuditor, '300');
        $this->auditee = $this->actingAsRole(RoleName::Auditee, '200');
        $this->head = $this->actingAsRole(RoleName::InternalAuditHead, '100');
        $this->audit = $this->auditWithFinding($this->head, $this->auditor, $this->auditee);
    }

    public function test_it_is_issued_complete_and_closes_the_activity_of_the_plan(): void
    {
        $finding = $this->audit->findings()->sole();
        $issue = fn (string $error): TestResponse => $this->send('issue_report')->assertUnprocessable()->assertJsonPath('error', fn (string $found): bool => str_contains($found, $error));

        $issue('No hay un informe');
        $this->send('save_report', ['conclusion' => 'x'], 'put')->assertOk();
        $issue('Falta el resultado');
        $this->send('save_report', self::report(), 'put')->assertOk();
        $issue('Falta el resumen de los hallazgos: 1');
        $this->send('save_report', self::report(['summaries' => [$finding->id => 'No se consigna a tiempo', 'otro' => 'x']]), 'put')->assertOk();
        $this->assertSame([$finding->id], array_keys(AuditReport::sole()->summaries));
        $issue('no ha enviado su plan');
        $this->actingAs($this->auditor, 'office')->send('issue_report')->assertForbidden();

        $this->actingAs($this->auditee, 'office');
        $plan = app(ImprovementPlanWriter::class)->openForAudit($this->audit);
        $plan->update(['status' => ImprovementPlanStatus::Submitted]);
        $this->actingAs($this->head, 'office')->send('issue_report')->assertOk();

        $this->assertSame(AuditStatus::Issued, $this->audit->refresh()->status);
        $this->assertSame(['2026-02-10', '2026-02-10'], [$this->audit->activity->done_on->toDateString(), $this->audit->unit->last_audited_on->toDateString()]);
        $this->send('save_report', self::report(), 'put')->assertUnprocessable()->assertJsonPath('error', fn (string $error): bool => str_starts_with($error, 'El informe ya se emitió'));
    }

    public function test_an_issued_report_never_changes_and_its_correction_is_another_version(): void
    {
        $finding = $this->audit->findings()->sole();
        $this->issue();
        $finding->update(['title' => 'Cambiado']);
        $this->assertSame('Recaudos sin consignar', AuditReportContent::of(AuditReport::sole())['findings'][0]['title']);

        $this->send('correct_report', ['reason' => 'El valor era otro'])->assertOk();
        $this->send('correct_report', ['reason' => 'Otra vez'])->assertUnprocessable();
        $this->assertCount(1, $this->mine()->inertiaProps('audit.reports'), 'The draft of the correction is not seen.');
        $this->actingAs($this->auditee, 'office')->get(route('office.mipg.internal_audit.my_audits.report', ['audit' => $this->audit, 'version' => 2, 'kind' => 'detailed']))->assertNotFound();
        $this->actingAs($this->head, 'office')->send('issue_report')->assertOk();
        $this->assertCount(2, $this->mine()->inertiaProps('audit.reports'));
        $this->assertSame(['Recaudos sin consignar', 'Cambiado'], AuditReport::query()->orderBy('version')->get()->map(fn (AuditReport $report): string => AuditReportContent::of($report)['findings'][0]['title'])->all());
    }

    public function test_the_executive_and_the_detailed_say_what_the_guide_asks(): void
    {
        $this->issue();
        $content = AuditReportContent::of(AuditReport::sole());
        $executive = view('pdf.internal-audit.report', ['report' => $content, 'isDetailed' => false])->render();
        $detailed = view('pdf.internal-audit.report', ['report' => $content, 'isDetailed' => true])->render();

        $this->assertStringContainsString('No se consigna a tiempo', $executive);
        $this->assertStringNotContainsString('Faltan 3 consignaciones', $executive);
        $this->assertStringNotContainsString('El equipo colaboró', $executive);
        $this->assertStringContainsString('Faltan 3 consignaciones', $detailed);
        $this->assertStringContainsString('El equipo colaboró', $detailed);

        foreach (['executive', 'detailed'] as $kind) {
            $this->assertStringStartsWith('%PDF', $this->get(route('office.mipg.internal_audit.audits.report', ['audit' => $this->audit, 'version' => 1, 'kind' => $kind]))->assertOk()->getContent());
        }
    }

    public function test_without_findings_the_audit_ends_with_its_report(): void
    {
        $this->audit->findings()->sole()->update(['status' => 'withdrawn']);
        $this->send('save_report', self::report(), 'put')->assertOk();
        $this->send('issue_report')->assertOk();
        $this->assertSame(AuditStatus::Closed, $this->audit->refresh()->status);
    }

    private function issue(): void
    {
        $this->send('save_report', self::report(['summaries' => [$this->audit->findings()->sole()->id => 'No se consigna a tiempo'], 'without_plan_reason' => 'La unidad no lo envió']), 'put')->assertOk();
        $this->send('issue_report')->assertOk();
    }

    private function mine(): TestResponse
    {
        $answer = $this->actingAs($this->auditee, 'office')->get(route('office.mipg.internal_audit.my_audits.show', $this->audit))->assertOk();
        $this->actingAs($this->head, 'office');

        return $answer;
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function report(array $changes = []): array
    {
        return ['strengths' => 'El equipo colaboró', 'result' => 'partial', 'conclusion' => 'Hay controles por mejorar', 'benefit' => '', 'summaries' => [], 'without_plan_reason' => '', 'recipients' => 'Alcalde y Comité', ...$changes];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function send(string $route, array $data = [], string $method = 'post'): TestResponse
    {
        return $this->json($method, route('office.mipg.internal_audit.audits.'.$route, $this->audit), $data);
    }
}
