<?php

namespace Tests\Office\Feature\Mipg\InternalAudit\Concerns;

use App\Enums\TenantFeature;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Mipg\InternalAudit\AuditUnit;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\InternalAudit\AuditUnitWriter;
use Closure;
use Database\Factories\Office\Models\OfficeUserFactory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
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
        $this->enableTenantFeatures(TenantFeature::InternalAudit, TenantFeature::FinancieroMainLine);
        $this->tenant->update(['financiero_api_token' => 'token']);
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

            return $this->financieroAnswer(['handed_over' => count($body['processes'])]);
        }

        $sent = $body['process'];
        $ids = array_column($this->financieroProcesses, 'id', 'ams_id');
        $repeated = array_filter($this->financieroProcesses, fn (array $row): bool => $row['prefix'] === $sent['prefix'] && $row['ams_id'] !== $sent['ams_id']);

        return $repeated === []
            ? $this->financieroAnswer(['id' => $ids[$sent['ams_id']] ?? 19, 'created' => ! isset($ids[$sent['ams_id']])])
            : $this->financieroAnswer(['error' => "El prefijo {$sent['prefix']} ya es de otro proceso."], 409);
    }
}
