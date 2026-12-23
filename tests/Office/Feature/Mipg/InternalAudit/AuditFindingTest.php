<?php

namespace Tests\Office\Feature\Mipg\InternalAudit;

use App\Office\Enums\Authorization\RoleName;
use App\Office\Enums\Mipg\InternalAudit\AuditStatus;
use App\Office\Enums\Mipg\InternalAudit\FindingCriticality;
use App\Office\Enums\Mipg\InternalAudit\FindingStatus;
use App\Office\Models\Mipg\InternalAudit\AuditFinding;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\InternalAudit\WorkingPaperWriter;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Office\Feature\Mipg\InternalAudit\Concerns\BuildsInternalAudit;
use Tests\TenantTestCase;

class AuditFindingTest extends TenantTestCase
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

    #[TestWith([1, 1, false, FindingCriticality::VeryLow])]
    #[TestWith([1, 1, true, FindingCriticality::Low])]
    #[TestWith([3, 4, false, FindingCriticality::High])]
    #[TestWith([5, 5, true, FindingCriticality::VeryHigh])]
    public function test_the_criticality_goes_up_when_the_risk_happened(int $probability, int $impact, bool $isMaterialized, FindingCriticality $expected): void
    {
        $this->assertSame($expected, FindingCriticality::of($probability, $impact, $isMaterialized));
    }

    public function test_the_findings_are_communicated_when_the_tests_are_done(): void
    {
        $audit = $this->auditInExecution($this->head, [$this->auditor], $this->auditee);
        $test = $audit->tests()->firstOrFail();
        $communicate = fn (string $until = '2026-02-17'): TestResponse => $this->actingAs($this->head, 'office')->send($audit, 'communicate', ['meeting_on' => '2026-02-12', 'answers_until' => $until]);

        $communicate()->assertUnprocessable()->assertJsonPath('error', 'Hay pruebas sin terminar o sin revisar: 1.');
        $this->actingAs($this->auditor, 'office');
        app(WorkingPaperWriter::class)->save($audit, $test->id, ['result' => 'exception', 'sources' => 'a', 'details' => 'b', 'conclusion' => 'c'], []);
        app(WorkingPaperWriter::class)->finish($audit, $test->id);
        $communicate()->assertUnprocessable()->assertJsonPath('error', 'Hay pruebas sin terminar o sin revisar: 1.');
        app(WorkingPaperWriter::class)->review($audit, $test->id, '');
        $communicate()->assertUnprocessable()->assertJsonPath('error', 'Hay pruebas que no cumplen y no tienen hallazgo: 1.');

        $this->actingAs($this->auditor, 'office')->send($audit, 'store_finding', self::findingData(['test' => $test->id]))->assertOk();
        $this->actingAs($this->auditee, 'office')->get(route('office.mipg.internal_audit.my_audits.show', $audit))->assertInertia(fn ($page) => $page->has('audit.findings', 0));
        $communicate('2026-02-11')->assertUnprocessable();
        $communicate()->assertOk();
        $this->assertSame(AuditStatus::Communication, $audit->refresh()->status);
        $communicate()->assertUnprocessable()->assertJsonPath('error', 'No hay hallazgos nuevos por comunicar.');

        $finding = AuditFinding::sole();
        $this->actingAs($this->auditor, 'office')->send($audit, 'update_finding', self::findingData(), ['finding' => $finding->id], 'put')->assertUnprocessable();
        // One that was missing is still added and communicated.
        $this->send($audit, 'store_finding', self::findingData(['title' => 'Otro']))->assertOk();
        $communicate()->assertOk();
        $this->assertSame(2, AuditFinding::query()->where('status', FindingStatus::Communicated)->count());
    }

    public function test_who_is_audited_argues_and_internal_control_decides_with_a_reason(): void
    {
        $audit = $this->auditWithFinding($this->head, $this->auditor, $this->auditee);
        $finding = AuditFinding::sole();
        $decide = fn (array $data): TestResponse => $this->actingAs($this->auditor, 'office')->send($audit, 'decide_finding', $data, ['finding' => $finding->id]);
        $respond = fn (array $data): TestResponse => $this->actingAs($this->auditee, 'office')->post(route('office.mipg.internal_audit.my_audits.respond_finding', ['audit' => $audit, 'finding' => $finding->id]), $data, ['Accept' => 'application/json']);

        $respond(['is_accepted' => '1'])->assertUnprocessable()->assertJsonPath('error', 'El hallazgo ya se decidió.');

        $finding->update(['status' => FindingStatus::Communicated, 'responded_at' => null, 'is_accepted' => null]);
        $decide(['is_confirmed' => true])->assertUnprocessable()->assertJsonPath('error', 'El auditado no ha respondido y tiene plazo hasta el 17/02/2026.');
        $respond(['is_accepted' => '0'])->assertUnprocessable()->assertJsonPath('error', 'Escriba por qué no acepta el hallazgo.');
        $respond(['is_accepted' => '0', 'response' => 'Se consignaron', 'files' => [UploadedFile::fake()->createWithContent('Consignaciones.pdf', "%PDF-1.4\n%%EOF")]])->assertOk();

        $this->get(route('office.mipg.internal_audit.my_audits.document', ['audit' => $audit, 'document' => $finding->documents()->first()->id]))->assertOk();
        $decide(['is_confirmed' => true])->assertUnprocessable();
        $decide(['is_confirmed' => false])->assertUnprocessable();
        $decide(['is_confirmed' => false, 'reason' => 'Las consignaciones existen'])->assertOk();
        $this->assertSame(FindingStatus::Withdrawn, $finding->refresh()->status);
        $decide(['is_confirmed' => true, 'reason' => 'Son de otro periodo'])->assertOk();
    }

    public function test_after_the_term_a_finding_is_confirmed_without_an_answer(): void
    {
        $audit = $this->auditWithFinding($this->head, $this->auditor, $this->auditee);
        AuditFinding::sole()->update(['status' => FindingStatus::Communicated, 'responded_at' => null, 'is_accepted' => null]);

        $this->travelTo('2026-02-18 10:00:00');
        $this->send($audit, 'decide_finding', ['is_confirmed' => true], ['finding' => AuditFinding::sole()->id])->assertOk();
    }

    public function test_the_head_who_audits_alone_needs_nobody_to_review(): void
    {
        $audit = $this->auditInExecution($this->head, [$this->head], $this->auditee);
        $test = $audit->tests()->firstOrFail();
        app(WorkingPaperWriter::class)->save($audit, $test->id, ['result' => 'satisfactory', 'sources' => 'a', 'details' => 'b', 'conclusion' => 'c'], []);
        app(WorkingPaperWriter::class)->finish($audit, $test->id);

        $this->send($audit, 'communicate', ['meeting_on' => '2026-02-12', 'answers_until' => '2026-02-12'])->assertOk();
    }

    public function test_only_a_draft_is_deleted(): void
    {
        $audit = $this->auditWithFinding($this->head, $this->auditor, $this->auditee);
        $this->send($audit, 'delete_finding', [], ['finding' => AuditFinding::sole()->id], 'delete')->assertUnprocessable();
        $this->send($audit, 'store_finding', self::findingData(['title' => 'Otro']))->assertOk();
        $this->send($audit, 'delete_finding', [], ['finding' => AuditFinding::query()->where('number', 2)->sole()->id], 'delete')->assertOk();
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $parameters
     */
    private function send(InternalAudit $audit, string $route, array $data = [], array $parameters = [], string $method = 'post'): TestResponse
    {
        return $this->json($method, route('office.mipg.internal_audit.audits.'.$route, ['audit' => $audit, ...$parameters]), $data);
    }
}
