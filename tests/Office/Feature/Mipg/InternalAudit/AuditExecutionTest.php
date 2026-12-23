<?php

namespace Tests\Office\Feature\Mipg\InternalAudit;

use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Mipg\InternalAudit\AuditDocument;
use App\Office\Models\Mipg\InternalAudit\AuditTest;
use App\Office\Models\Mipg\InternalAudit\InformationRequest;
use App\Office\Models\Mipg\InternalAudit\InternalAudit;
use App\Office\Models\OfficeUser;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Office\Feature\Mipg\InternalAudit\Concerns\BuildsInternalAudit;
use Tests\TenantTestCase;

class AuditExecutionTest extends TenantTestCase
{
    use BuildsInternalAudit;

    private OfficeUser $head;

    private OfficeUser $auditor;

    private OfficeUser $auditee;

    private InternalAudit $audit;

    private AuditTest $test;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->startOfInternalAudit();
        $this->auditor = $this->actingAsRole(RoleName::InternalAuditor, '300');
        $this->auditee = $this->actingAsRole(RoleName::Auditee, '200');
        $this->head = $this->actingAsRole(RoleName::InternalAuditHead, '100');
        $this->audit = $this->auditInExecution($this->head, [$this->auditor], $this->auditee);
        $this->test = $this->audit->tests()->firstOrFail();
        $this->actingAs($this->auditor, 'office');
    }

    public function test_information_is_asked_for_handed_over_returned_and_taken(): void
    {
        $this->send('store_request', ['description' => 'Extractos', 'due_on' => '2026-02-09'])->assertUnprocessable()->assertJsonPath('error', 'La fecha límite ya pasó.');
        $this->send('store_request', ['description' => 'Extractos', 'due_on' => '2026-02-20'])->assertOk();
        $request = InformationRequest::sole();
        $this->send('review_request', [], ['information' => $request->id])->assertUnprocessable();

        $this->actingAs($this->auditee, 'office');
        $this->get($this->mine('show'))->assertInertia(fn ($page) => $page->has('audit.requests', 1)->where('audit.pending', ['Entregar la información de una solicitud']));
        $this->answer($request, [])->assertUnprocessable()->assertJsonPath('error', 'Escriba una respuesta o agregue un archivo.');
        $this->answer($request, ['answer' => 'Van enero y febrero', 'files' => [self::pdf('Extractos enero.pdf')]])->assertOk();
        $this->answer($request, ['answer' => 'Otra vez', 'files' => [self::pdf('sobra.pdf')]])->assertUnprocessable();
        $this->assertCount(1, Storage::disk('local')->allFiles(), 'A refused answer leaves no file.');

        $this->actingAs($this->auditor, 'office');
        $this->send('delete_request', [], ['information' => $request->id], 'delete')->assertUnprocessable();
        $this->send('review_request', ['reason' => 'Falta marzo'], ['information' => $request->id])->assertOk();
        $this->actingAs($this->auditee, 'office')->answer($request, ['files' => [self::pdf('Extracto marzo.pdf')]])->assertOk();
        $this->actingAs($this->auditor, 'office')->send('review_request', [], ['information' => $request->id])->assertOk();

        $this->assertSame(['accepted', 2], [$request->refresh()->status->value, $request->documents()->count()]);
        $this->assertStringStartsWith('%PDF', $this->get($this->url('document', ['document' => $request->documents()->first()->id]))->assertOk()->streamedContent());
        $this->deleteJson($this->url('delete_document', ['document' => $request->documents()->first()->id]))->assertUnprocessable();
    }

    public function test_a_working_paper_is_finished_and_reviewed_by_somebody_else(): void
    {
        $paper = ['test' => $this->test->id];
        $this->send('finish_paper', [], $paper)->assertUnprocessable()->assertJsonPath('error', 'Falta el resultado, las fuentes, el detalle o la conclusión.');
        $this->send('save_paper', [...self::paper(), 'files' => [self::pdf('Conciliación.pdf')]], $paper, 'put')->assertOk();
        $this->send('delete_test', [], $paper, 'delete')->assertUnprocessable();
        $this->send('review_paper', [], $paper)->assertUnprocessable();
        $this->send('finish_paper', [], $paper)->assertOk();

        $this->send('save_paper', self::paper(), $paper, 'put')->assertUnprocessable();
        $this->deleteJson($this->url('delete_document', ['document' => $this->test->documents()->first()->id]))->assertUnprocessable();
        $this->send('review_paper', [], $paper)->assertUnprocessable()->assertJsonPath('error', 'Lo revisa alguien distinto de quien lo terminó.');

        $this->actingAs($this->head, 'office')->send('review_paper', ['note' => 'Falta la muestra'], $paper)->assertOk();
        $this->assertSame([null, 'Falta la muestra'], [$this->test->refresh()->finished_at, $this->test->review_note]);
        $this->deleteTestIsRefused($paper);
        $this->actingAs($this->auditor, 'office')->send('finish_paper', [], $paper)->assertOk();
        $this->actingAs($this->head, 'office')->send('review_paper', [], $paper)->assertOk();
        $this->assertSame($this->head->id, $this->test->refresh()->reviewed_by);

        // Reviewed, only the head opens it again.
        $this->actingAs($this->auditor, 'office')->send('review_paper', ['note' => 'Otra cosa'], $paper)->assertUnprocessable();
        $this->actingAs($this->head, 'office')->send('review_paper', ['note' => 'Otra cosa'], $paper)->assertOk();
    }

    public function test_who_is_audited_never_reads_the_working_papers(): void
    {
        $this->send('save_paper', [...self::paper(), 'files' => [self::pdf('Conciliación.pdf')]], ['test' => $this->test->id], 'put')->assertOk();
        $this->send('attach', ['files' => [self::pdf('Acta de apertura.pdf')]])->assertOk();
        $this->assertSame(2, AuditDocument::count());

        foreach (AuditDocument::all() as $document) {
            $this->actingAs($this->auditee, 'office');
            $this->get($this->mine('document', ['document' => $document->id]))->assertNotFound();
            $this->get($this->url('document', ['document' => $document->id]))->assertForbidden();
        }

        $this->get($this->mine('show'))->assertOk()->assertInertia(fn ($page) => $page->missing('audit.tests')->missing('audit.documents'));
    }

    public function test_the_documents_of_the_audit_are_added_and_removed(): void
    {
        $this->send('attach', ['files' => [UploadedFile::fake()->create('macro.exe', 1)]])->assertUnprocessable();
        $this->send('attach')->assertUnprocessable();
        $this->assertSame([], Storage::disk('local')->allFiles());

        $this->send('attach', ['files' => [self::pdf('Acta de apertura.pdf')]])->assertOk();
        $this->assertCount(1, Storage::disk('local')->allFiles());
        $this->deleteJson($this->url('delete_document', ['document' => AuditDocument::sole()->id]))->assertOk();
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_who_joined_the_team_declares_before_working(): void
    {
        $other = OfficeUser::query()->findOrFail($this->auditor->id);
        $this->audit->members()->where('office_user_id', $other->id)->update(['declared_at' => null]);

        $this->send('save_paper', self::paper(), ['test' => $this->test->id], 'put')->assertUnprocessable()->assertJsonPath('error', 'Declare primero si tiene conflictos de interés en esta auditoría.');
    }

    /**
     * @param  array<string, string>  $paper
     */
    private function deleteTestIsRefused(array $paper): void
    {
        $this->send('delete_test', [], $paper, 'delete')->assertUnprocessable()->assertJsonPath('error', 'La prueba ya tiene resultado o evidencia.');
    }

    /**
     * @return array<string, string>
     */
    private static function paper(): array
    {
        return ['result' => 'exception', 'sources' => 'Extractos y recibos', 'details' => 'Faltan 3 consignaciones', 'conclusion' => 'El control no operó'];
    }

    private static function pdf(string $name): UploadedFile
    {
        return UploadedFile::fake()->createWithContent($name, "%PDF-1.4\n%%EOF");
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function answer(InformationRequest $request, array $data): TestResponse
    {
        return $this->post($this->mine('answer_request', ['information' => $request->id]), $data, ['Accept' => 'application/json']);
    }

    /**
     * @param  array<string, string>  $parameters
     */
    private function mine(string $route, array $parameters = []): string
    {
        return route('office.mipg.internal_audit.my_audits.'.$route, ['audit' => $this->audit, ...$parameters]);
    }

    /**
     * @param  array<string, string>  $parameters
     */
    private function url(string $route, array $parameters = []): string
    {
        return route('office.mipg.internal_audit.audits.'.$route, ['audit' => $this->audit, ...$parameters]);
    }

    /**
     * @param  array<string, mixed>  $data
     * @param  array<string, string>  $parameters
     */
    private function send(string $route, array $data = [], array $parameters = [], string $method = 'post'): TestResponse
    {
        return $this->post($this->url($route, $parameters), [...$data, ...($method === 'post' ? [] : ['_method' => $method])], ['Accept' => 'application/json']);
    }
}
