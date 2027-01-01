<?php

namespace Tests\Office\Feature\Mipg\InternalAudit\Concerns;

use App\Enums\TenantFeature;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Mipg\InternalAudit\AuditPlan;
use App\Office\Models\Mipg\InternalAudit\AuditUnit;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Models\OfficeUser;
use App\Office\Services\Financiero\Bridge\Messages\QualityProcessesSave;
use App\Office\Services\Mipg\InternalAudit\AuditPlanWriter;
use App\Office\Services\Mipg\InternalAudit\AuditTestWriter;
use App\Office\Services\Mipg\InternalAudit\AuditUnitWriter;
use App\Office\Services\Mipg\InternalAudit\FindingWriter;
use App\Office\Services\Mipg\InternalAudit\InternalAuditWriter;
use App\Office\Services\Mipg\InternalAudit\WorkingPaperWriter;
use Closure;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Testing\PendingCommand;
use RuntimeException;
use Spatie\Activitylog\Models\Activity;

/**
 * What the internal audit tests start from: today is 2026-02-10 in Colombia,
 * and the Financiero of the tenant has two dependencies, three employees (ANA
 * 100, LUIS 200, EVA 300) and four processes, one of them inactive and
 * another only an input of the map.
 */
trait BuildsInternalAudit
{
    /** Whether the faked Financiero answers. */
    protected bool $financieroAnswers = true;

    /** @var list<array<string, mixed>> the `calprocesos` of the faked Financiero */
    protected array $financieroProcesses = [
        ['id' => 1, 'name' => 'GESTIÓN FINANCIERA', 'classification' => '3', 'prefix' => 'GFI', 'is_active' => true, 'ams_id' => null],
        ['id' => 2, 'name' => 'CONTRATACIÓN', 'classification' => '2', 'prefix' => 'CON', 'is_active' => true, 'ams_id' => null],
        ['id' => 5, 'name' => 'ARCHIVADO', 'classification' => '1', 'prefix' => 'ARC', 'is_active' => false, 'ams_id' => null],
        ['id' => 7, 'name' => 'NECESIDADES', 'classification' => '5', 'prefix' => 'ENT', 'is_active' => true, 'ams_id' => null],
    ];

    protected function startOfInternalAudit(): void
    {
        $this->enableTenantFeatures(TenantFeature::InternalAudit);
        $this->tenant->update(['financiero_api_token' => 'token']);
        $this->financieroSpeaks(capabilities: [QualityProcessesSave::CAPABILITY]);
        $this->travelTo('2026-02-10 15:00:00');
        Cache::flush();
        Http::preventStrayRequests();
        Http::fake([
            '*/organization' => fn () => $this->financieroAnswer([
                'dependencies' => [['code' => 1, 'name' => 'DESPACHO', 'is_active' => true], ['code' => 2, 'name' => 'HACIENDA', 'is_active' => true]],
                'employees' => [
                    ['identification_number' => '100', 'name' => 'ANA PEREZ', 'position' => 'Alcalde', 'dependency_code' => 1],
                    ['identification_number' => '200', 'name' => 'LUIS DIAZ', 'position' => 'Tesorero', 'dependency_code' => 2],
                    ['identification_number' => '300', 'name' => 'EVA RUIZ', 'position' => 'Auxiliar', 'dependency_code' => 2],
                ],
            ]),
            '*/quality-processes' => fn () => $this->financieroAnswer(['processes' => $this->financieroProcesses, 'orphan_documents' => [['process' => '18', 'documents' => 3]]]),
            '*/quality-processes-save' => fn (Request $request) => $this->saveInFinanciero($request->data()),
        ]);
    }

    protected function financieroGoesDown(): void
    {
        $this->financieroAnswers = false;
        Cache::flush();
    }

    protected function actingAsRole(RoleName $role, ?string $document = null): OfficeUser
    {
        $user = OfficeUserFactory::new()->withRole($role)->create(['identification_number' => $document]);
        $this->actingAs($user, 'office');

        return $user;
    }

    /**
     * A dependency LUIS (200) answers for, unless told otherwise.
     *
     * @param  array<string, mixed>  $changes
     */
    protected function unit(string $name = 'Tesorería', array $changes = []): AuditUnit
    {
        return app(AuditUnitWriter::class)->save(null, [
            'kind' => 'dependency', 'name' => $name, 'dependency_code' => 2, 'owner_identification' => '200', 'legal_basis' => '', 'last_audited_on' => null, 'notes' => '', 'is_active' => true, ...$changes,
        ]);
    }

    /**
     * The audit of a unit LUIS (200) answers for, just opened by the head,
     * who stays signed in.
     *
     * @param  list<OfficeUser>  $team
     */
    protected function openAudit(array $team): InternalAudit
    {
        $plan = AuditPlan::query()->where('year', 2026)->first() ?? app(AuditPlanWriter::class)->create(2026);
        $activity = app(AuditPlanWriter::class)->saveActivity($plan, null, [
            'kind' => 'audit', 'unit' => $this->unit()->number, 'name' => '', 'responsible' => '', 'starts_on' => '2026-02-01', 'ends_on' => '2026-04-30', 'auditor_days' => 20, 'reason' => 'Prueba',
        ]);

        if (! $plan->refresh()->isApproved()) {
            app(AuditPlanWriter::class)->approve($plan, '1', '2026-01-30');
        }

        return app(InternalAuditWriter::class)->open($activity->id, array_column($team, 'id'))->refresh();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected static function planning(array $changes = []): array
    {
        return [
            'title' => 'Auditoría a Tesorería', 'auditee' => '200', 'delegate' => '300', 'objective' => 'Evaluar los recaudos', 'scope' => 'Los recaudos de 2025', 'criteria' => 'Ley 87 de 1993', 'understanding' => '',
            'period_from' => '2025-01-01', 'period_until' => '2025-12-31', 'starts_on' => '2026-02-01', 'ends_on' => '2026-04-30', 'opening_on' => null, 'control_threshold' => 70, ...$changes,
        ];
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected static function testData(OfficeUser $auditor, array $changes = []): array
    {
        return [
            'risk' => null, 'kind' => 'substantive', 'name' => 'Recaudos sin consignar', 'criterion' => 'Decreto 1068', 'procedure' => 'Comparar recibos y extractos', 'sampling' => 'all', 'population' => '', 'sample' => '',
            'sampling_reason' => '', 'assigned_to' => $auditor->id, 'due_on' => null, ...$changes,
        ];
    }

    /**
     * The audit with its letters signed and its programme approved: one test
     * of the first auditor. The head stays signed in.
     *
     * @param  list<OfficeUser>  $team
     */
    protected function auditInExecution(OfficeUser $head, array $team, OfficeUser $auditee): InternalAudit
    {
        $audit = $this->openAudit($team);
        app(InternalAuditWriter::class)->plan($audit, self::planning());
        app(InternalAuditWriter::class)->signCommitment($audit);
        app(AuditTestWriter::class)->save($audit, null, self::testData($team[0]));

        foreach ($team as $member) {
            $this->actingAs($member, 'office');
            app(InternalAuditWriter::class)->declare($audit, '');
        }

        $this->actingAs($auditee, 'office');
        app(InternalAuditWriter::class)->signRepresentation($audit);
        $this->actingAs($head, 'office');
        app(InternalAuditWriter::class)->approveProgramme($audit);

        return $audit->refresh();
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    protected static function findingData(array $changes = []): array
    {
        return [
            'test' => null, 'title' => 'Recaudos sin consignar', 'criterion' => 'Decreto 1068', 'condition' => 'Faltan 3 consignaciones', 'cause' => 'Nadie concilia', 'effect' => 'Pérdida de recursos',
            'recommendation' => 'Conciliar cada día', 'probability' => 3, 'impact' => 4, 'is_materialized' => false, ...$changes,
        ];
    }

    /**
     * The audit with its only test failed and reviewed, its finding
     * communicated and accepted by who is audited, and confirmed. The head
     * stays signed in.
     */
    protected function auditWithFinding(OfficeUser $head, OfficeUser $auditor, OfficeUser $auditee): InternalAudit
    {
        $audit = $this->auditInExecution($head, [$auditor], $auditee);
        $test = $audit->tests()->firstOrFail();
        $this->actingAs($auditor, 'office');
        app(WorkingPaperWriter::class)->save($audit, $test->id, ['result' => 'exception', 'sources' => 'Extractos', 'details' => 'Faltan 3', 'conclusion' => 'No operó'], []);
        app(WorkingPaperWriter::class)->finish($audit, $test->id);
        $finding = app(FindingWriter::class)->save($audit, null, self::findingData(['test' => $test->id]));
        $this->actingAs($head, 'office');
        app(WorkingPaperWriter::class)->review($audit, $test->id, '');
        app(FindingWriter::class)->communicate($audit, '2026-02-10', '2026-02-17');
        $this->actingAs($auditee, 'office');
        app(FindingWriter::class)->respond($audit, $finding->id, true, '', []);
        $this->actingAs($head, 'office');
        app(FindingWriter::class)->decide($audit, $finding->id, true, '');

        return $audit->refresh();
    }

    protected function assertRefused(string $message, Closure $action): void
    {
        try {
            $action();
        } catch (RuntimeException $e) {
            $this->assertStringContainsString($message, $e->getMessage());

            return;
        }

        $this->fail("Expected: {$message}");
    }

    /**
     * What the last entry of the audit trail says changed.
     *
     * @return Collection<string, mixed>
     */
    protected function lastAudit(): Collection
    {
        return Activity::query()->latest('id')->firstOrFail()->attribute_changes;
    }

    private function financieroAnswer(mixed $body, int $status = 200): mixed
    {
        return $this->financieroAnswers ? Http::response($body, $status) : Http::response(['error' => 'It could not be read.'], 500);
    }

    /**
     * As api/quality-processes-save.php of Financiero.
     *
     * @param  array<string, mixed>  $body
     */
    private function saveInFinanciero(array $body): mixed
    {
        if (isset($body['processes'])) {
            $this->financieroProcesses = array_values($body['processes']);

            return $this->financieroRecorded(['handed_over' => count($body['processes'])]);
        }

        $sent = $body['process'];
        $ids = array_column($this->financieroProcesses, 'id', 'ams_id');
        $repeated = array_filter($this->financieroProcesses, fn (array $row): bool => $row['prefix'] === $sent['prefix'] && $row['ams_id'] !== $sent['ams_id']);

        return $repeated === []
            ? $this->financieroRecorded(['id' => $ids[$sent['ams_id']] ?? 19, 'created' => ! isset($ids[$sent['ams_id']])])
            : $this->financieroRefuses('data.conflict', "El prefijo {$sent['prefix']} ya es de otro proceso.", 409);
    }

    /**
     * The envelope of the bridge contract.
     *
     * @param  array<string, mixed>  $data
     */
    protected function financieroRecorded(array $data): mixed
    {
        return $this->financieroAnswer(['ok' => true, 'outcome' => 'recorded', 'code' => null, 'retryable' => false, 'message' => 'Guardado.', ...$data]);
    }

    protected function financieroRefuses(string $code, string $message, int $status): mixed
    {
        return $this->financieroAnswer(['ok' => false, 'outcome' => null, 'code' => $code, 'retryable' => false, 'message' => $message, 'error' => $message], $status);
    }

    /**
     * It ends with findings: the documents of a process that no longer exists.
     *
     * @param  array<string, mixed>  $options
     */
    private function bringFromFinanciero(array $options = []): PendingCommand
    {
        return $this->artisan('dfu:quality', ['--tenant' => [$this->tenant->id], ...$options]);
    }
}
