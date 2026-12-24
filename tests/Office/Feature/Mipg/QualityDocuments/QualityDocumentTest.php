<?php

namespace Tests\Office\Feature\Mipg\QualityDocuments;

use App\Enums\TenantFeature;
use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Mipg\Processes\QualityProcess;
use App\Office\Models\Mipg\QualityDocuments\QualityDocument;
use App\Office\Models\Mipg\QualityDocuments\QualityDocumentVersion;
use Illuminate\Http\Client\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Office\Feature\Mipg\InternalAudit\Concerns\BuildsInternalAudit;
use Tests\TenantTestCase;

/**
 * The Financiero of the tenant has three documents: a policy of the process 1
 * being improved, a repealed format of the process 2 whose file is gone, and
 * a procedure of the process 18, which does not exist, without version.
 */
class QualityDocumentTest extends TenantTestCase
{
    use BuildsInternalAudit;

    private const array DOCUMENT = [
        'code' => 'GFI-50223-PO-001', 'sequence' => 1, 'process' => 1, 'type' => 1, 'policy' => 2, 'alternate_code' => 'A-1', 'title' => 'POLÍTICA DE RECAUDOS', 'is_repealed' => false, 'is_in_improvement' => true, 'improvement_on' => '2024-06-01',
        'version' => '1.9', 'approved_on' => '2024-05-06', 'responsible_identification' => '555', 'responsible_name' => 'QUIEN YA NO ESTÁ', 'is_change' => true, 'changes' => 'Se ajustó', 'file' => 'GFI-50223-PO-001.pdf',
    ];

    protected function setUp(): void
    {
        parent::setUp();

        $this->startOfInternalAudit();
        $this->tenant->run(fn () => TenantFeature::InternalAudit->deactivate($this->tenant));
        $this->enableTenantFeatures(TenantFeature::QualityDocuments);
        Storage::fake('local');
        Http::fake([
            '*/quality-documents' => fn () => $this->financieroAnswers ? Http::response([
                'entity_code' => '50223',
                'types' => [['number' => 1, 'name' => 'POLITICA', 'prefix' => 'PO', 'is_active' => true], ['number' => 2, 'name' => 'FORMATO', 'prefix' => 'FO', 'is_active' => true], ['number' => 4, 'name' => 'PROCEDIMIENTO', 'prefix' => 'PR', 'is_active' => true]],
                'policies' => [['number' => 2, 'name' => 'RIESGO', 'is_active' => true]],
                'documents' => [
                    self::DOCUMENT,
                    [...self::DOCUMENT, 'code' => 'CON-50223-FO-003', 'sequence' => 3, 'process' => 2, 'type' => 2, 'policy' => null, 'is_repealed' => true, 'file' => 'CON-50223-FO-003.xls'],
                    [...self::DOCUMENT, 'code' => 'XXX-50223-PR-001', 'process' => 18, 'type' => 4, 'policy' => null, 'is_in_improvement' => false, 'version' => '', 'approved_on' => null, 'file' => null],
                ],
            ]) : Http::response([], 500),
            '*/quality-document-file*' => fn (Request $request) => str_contains($request->url(), 'GFI-') ? Http::response('%PDF-1.4 contenido') : Http::response(['error' => 'x'], 404),
        ]);
        $this->actingAsRole(RoleName::QualityManager, '100');
    }

    private function bringAll(): void
    {
        $this->postJson(route('office.mipg.processes.bring'))->assertOk();
        $this->postJson(route('office.mipg.quality_documents.bring'))->assertOk();
        $this->postJson(route('office.mipg.quality_documents.bring_files'))->assertOk()->assertJsonPath('pending_files', 0);
    }

    /**
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    private static function data(array $changes = []): array
    {
        return [
            'process' => 1, 'type' => 4, 'policy' => null, 'title' => 'Pago de cuentas', 'alternate_code' => '', 'version' => '1.0', 'approved_on' => '2026-02-01', 'responsible' => '200', 'is_change' => false, 'changes' => '',
            'file' => UploadedFile::fake()->createWithContent('pago.pdf', '%PDF-1.4 uno'), ...$changes,
        ];
    }

    private function send(string $route, array $data, ?string $code = null): TestResponse
    {
        return $this->post(route('office.mipg.quality_documents.'.$route, $code), $data, ['Accept' => 'application/json']);
    }

    private function document(string $code): QualityDocument
    {
        return QualityDocument::query()->where('code', $code)->firstOrFail();
    }

    public function test_the_documents_are_brought_with_what_financiero_knew_and_their_files(): void
    {
        $this->bringAll();

        $policy = $this->document('GFI-50223-PO-001');
        $this->assertSame(['in_improvement', '2024-06-01', 'RIESGO', 1], [$policy->status->value, $policy->status_on->toDateString(), $policy->policy->name, $policy->process->number]);
        $this->assertSame(['1.9', 'Se ajustó', 'QUIEN YA NO ESTÁ', null], array_values($policy->latestVersion->only(['version', 'changes', 'responsible_name', 'legacy_file'])));
        Storage::disk('local')->assertExists($policy->latestVersion->path);
        $this->assertSame(['repealed', null], [$this->document('CON-50223-FO-003')->status->value, $this->document('CON-50223-FO-003')->latestVersion->path]);
        $this->assertSame([null, 18], array_values($this->document('XXX-50223-PR-001')->only(['quality_process_id', 'legacy_process'])));
    }

    public function test_bringing_them_again_changes_nothing_but_the_processes_that_were_missing(): void
    {
        $this->postJson(route('office.mipg.quality_documents.bring'))->assertOk()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'traídos: 3') && str_contains($message, 'Sin proceso: 3'));
        $this->document('GFI-50223-PO-001')->update(['title' => 'Otro']);
        $this->postJson(route('office.mipg.processes.bring'))->assertOk();

        $this->postJson(route('office.mipg.quality_documents.bring'))->assertOk()->assertJsonPath('message', fn (string $message): bool => str_contains($message, 'No había') && str_contains($message, 'Sin proceso: 1'));

        $this->assertSame([3, 3, 'Otro', 1], [QualityDocument::count(), QualityDocumentVersion::count(), $this->document('GFI-50223-PO-001')->title, $this->document('GFI-50223-PO-001')->process->number]);
    }

    public function test_nothing_is_written_when_financiero_does_not_answer(): void
    {
        $this->financieroGoesDown();

        $this->postJson(route('office.mipg.quality_documents.bring'))->assertUnprocessable()->assertJsonPath('error', fn (string $error): bool => str_contains($error, 'no responde'));
        $this->assertSame(0, QualityDocument::count());
    }

    public function test_a_document_gets_the_next_code_of_its_process_and_type(): void
    {
        $this->bringAll();

        $this->send('store', self::data())->assertOk()->assertJsonPath('id', 'GFI-50223-PR-001');
        $this->send('store', self::data())->assertOk()->assertJsonPath('id', 'GFI-50223-PR-002');
        $this->send('store', self::data(['process' => 2, 'type' => 2]))->assertOk()->assertJsonPath('id', 'CON-50223-FO-004');
        $this->assertSame('LUIS DIAZ', $this->document('GFI-50223-PR-001')->latestVersion->responsible_name);
    }

    /**
     * @param  array<string, mixed>  $changes
     */
    #[DataProvider('refusedDocuments')]
    public function test_a_wrong_document_is_refused_and_its_file_does_not_stay(array $changes, string $message): void
    {
        $this->bringAll();
        $files = count(Storage::disk('local')->allFiles());

        $this->send('store', self::data($changes))->assertUnprocessable()->assertSee($message, false);
        $this->assertSame([3, $files], [QualityDocument::count(), count(Storage::disk('local')->allFiles())]);
    }

    /**
     * @return array<string, array{0: array<string, mixed>, 1: string}>
     */
    public static function refusedDocuments(): array
    {
        return [
            'inactive process' => [['process' => 5], 'inactivo'],
            'policy missing' => [['type' => 1], 'Escoja la pol'],
            'future approval' => [['approved_on' => '2026-02-11'], 'futura'],
            'version format' => [['version' => '1'], 'como 1.0'],
            'unknown responsible' => [['responsible' => '999'], 'no tiene un cargo activo'],
            'file format' => [['file' => UploadedFile::fake()->create('x.exe', 1)], 'formato admitido'],
        ];
    }

    public function test_a_document_needs_the_code_of_the_entity(): void
    {
        $this->bringAll();
        $this->tenant->run(fn () => \DB::table('quality_document_settings')->delete());

        $this->send('store', self::data())->assertUnprocessable()->assertJsonPath('error_key', 'exceptions.office.quality_documents.without_entity_code');
    }

    public function test_a_new_version_keeps_the_ones_before_and_ends_the_improvement(): void
    {
        $this->bringAll();
        $code = 'GFI-50223-PO-001';

        // 1.10 comes after 1.9.
        $this->send('add_version', self::data(['version' => '1.9']), $code)->assertUnprocessable()->assertJsonPath('error', 'La versión debe ser mayor que la 1.9.');
        $this->send('add_version', self::data(['version' => '1.10', 'is_change' => true, 'changes' => 'Nueva norma']), $code)->assertOk();

        $document = $this->document($code);
        $this->assertSame(['current', ['1.10', '1.9']], [$document->status->value, $document->versions->pluck('version')->all()]);
        $this->get(route('office.mipg.quality_documents.file', [$code, 1]))->assertOk()->assertStreamedContent('%PDF-1.4 contenido');
        $this->get(route('office.mipg.quality_documents.file', [$code, 2]))->assertStreamedContent('%PDF-1.4 uno');
        $this->get(route('office.mipg.quality_documents.show', $code))->assertInertia(fn (AssertableInertia $page) => $page->component('mipg/quality-documents/Show')->where('document.next_version', '1.11')->count('document.versions', 2)->where('neighbors.previous', 'CON-50223-FO-003')->where('neighbors.next', 'XXX-50223-PR-001'));
    }

    public function test_correcting_a_document_replaces_its_file_only_when_another_is_given(): void
    {
        $this->bringAll();
        $code = 'GFI-50223-PO-001';
        $path = $this->document($code)->latestVersion->path;
        $data = ['_method' => 'put', ...self::data(['policy' => 2, 'version' => '1.9', 'responsible' => '555', 'title' => 'Recaudos'])];
        unset($data['file'], $data['type']);

        // Who left the entity stays as it was written.
        $this->send('update', $data, $code)->assertOk();
        $this->assertSame(['Recaudos', $path, 'QUIEN YA NO ESTÁ'], [$this->document($code)->title, $this->document($code)->latestVersion->path, $this->document($code)->latestVersion->responsible_name]);

        $this->send('update', [...$data, 'file' => UploadedFile::fake()->createWithContent('nuevo.pdf', '%PDF-1.4 dos')], $code)->assertOk();
        $this->assertSame('nuevo.pdf', $this->document($code)->latestVersion->original_name);
        Storage::disk('local')->assertMissing($path);
        $this->send('update', [...$data, 'process' => 2], $code)->assertUnprocessable()->assertJsonPath('error_key', 'exceptions.office.quality_documents.process_fixed');
    }

    public function test_a_document_without_process_can_be_given_one(): void
    {
        $this->bringAll();
        $data = ['_method' => 'put', ...self::data(['process' => 2])];
        unset($data['file']);

        $this->send('update', $data, 'XXX-50223-PR-001')->assertOk();
        $this->assertSame(2, $this->document('XXX-50223-PR-001')->process->number);
    }

    public function test_a_document_is_improved_repealed_with_a_reason_and_restored(): void
    {
        $this->bringAll();
        $code = 'XXX-50223-PR-001';

        $this->send('improve', [], $code)->assertOk();
        $this->send('improve', [], $code)->assertUnprocessable();
        $this->send('repeal', [], $code)->assertJsonValidationErrorFor('reason');
        $this->send('repeal', ['reason' => 'Se unió a otro'], $code)->assertOk();
        $this->assertSame(['repealed', 'Se unió a otro', '2026-02-10'], [$this->document($code)->status->value, $this->document($code)->status_reason, $this->document($code)->status_on->toDateString()]);
        $this->send('improve', [], $code)->assertUnprocessable();
        $this->send('add_version', self::data(), $code)->assertUnprocessable();
        $this->send('restore', [], $code)->assertOk();
        $this->assertSame('current', $this->document($code)->status->value);
    }

    public function test_the_lists_and_their_spreadsheets_open(): void
    {
        $this->bringAll();

        $this->get(route('office.mipg.quality_documents.index'))->assertInertia(fn (AssertableInertia $page) => $page->component('mipg/quality-documents/Index')->count('documents', 3)->where('documents.0.code', 'GFI-50223-PO-001')->where('documents.2.process_number', null));
        $this->get(route('office.mipg.quality_documents.changes', ['year' => 2024]))->assertInertia(fn (AssertableInertia $page) => $page->component('mipg/quality-documents/Changes')->count('versions', 2)->where('years', [2026, 2024]));
        $this->assertNotSame('', $this->get(route('office.mipg.quality_documents.excel', ['search' => 'politica', 'process' => '1']))->assertOk()->streamedContent());
        $this->assertNotSame('', $this->get(route('office.mipg.quality_documents.changes_excel', ['year' => 2024]))->assertOk()->streamedContent());
    }

    public function test_the_map_has_the_active_processes_with_the_documents_that_apply(): void
    {
        $this->bringAll();

        $this->get(route('office.mipg.process_map.index'))->assertInertia(fn (AssertableInertia $page) => $page->component('mipg/process-map/Index')
            ->where('processes', fn ($processes): bool => collect($processes)->pluck('documents', 'number')->all() === [1 => 1, 2 => 0, 7 => 0]));
    }

    public function test_the_types_and_policies_are_kept_here(): void
    {
        $this->bringAll();
        $types = 'office.mipg.quality_document_types.';

        $this->get(route($types.'index'))->assertOk();
        $this->postJson(route($types.'store'), ['name' => 'Manual', 'prefix' => 'ma', 'is_active' => true])->assertOk()->assertJsonPath('message', 'Guardado con el código 5.');
        $this->postJson(route($types.'store'), ['name' => 'Otro', 'prefix' => 'MA', 'is_active' => true])->assertJsonValidationErrorFor('prefix');
        $this->putJson(route($types.'update', 1), ['name' => 'Política', 'prefix' => 'PX', 'is_active' => true])->assertJsonValidationErrorFor('prefix');
        $this->postJson(route($types.'store_policy'), ['name' => 'Operación', 'is_active' => true])->assertOk();
        $this->putJson(route($types.'update_policy', 2), ['name' => 'Riesgos', 'is_active' => false])->assertOk();
    }

    public function test_who_only_reads_changes_nothing_and_the_feature_hides_it_all(): void
    {
        $this->bringAll();
        $this->actingAsRole(RoleName::Auditor);

        $this->get(route('office.mipg.quality_documents.index'))->assertOk();
        $this->send('repeal', ['reason' => 'x'], 'GFI-50223-PO-001')->assertForbidden();
        $this->postJson(route('office.mipg.quality_documents.bring'))->assertForbidden();

        TenantFeature::QualityDocuments->deactivate($this->tenant);
        $this->get(route('office.mipg.quality_documents.index'))->assertNotFound();
        $this->get(route('office.mipg.process_map.index'))->assertNotFound();
        $this->get(route('office.mipg.processes.index'))->assertNotFound();
        $this->assertSame(4, QualityProcess::count());
    }
}
