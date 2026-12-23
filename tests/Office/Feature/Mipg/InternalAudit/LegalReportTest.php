<?php

namespace Tests\Office\Feature\Mipg\InternalAudit;

use App\Office\Enums\Authorization\RoleName;
use App\Office\Models\Mipg\InternalAudit\LegalReport;
use App\Office\Models\Mipg\InternalAudit\LegalReportKind;
use App\Office\Services\Mipg\InternalAudit\LegalReportCalendar;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\Office\Feature\Mipg\InternalAudit\Concerns\BuildsInternalAudit;
use Tests\TenantTestCase;

class LegalReportTest extends TenantTestCase
{
    use BuildsInternalAudit;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->startOfInternalAudit();
        $this->actingAsRole(RoleName::InternalAuditHead, '100');
    }

    #[TestWith(['02-28', '2026-02-28'])]
    #[TestWith(['03-V3', '2026-03-20'])]
    #[TestWith(['04-31', '2026-04-30'])]
    #[TestWith(['', null])]
    #[TestWith(['13-01', null])]
    public function test_the_day_it_is_due(string $day, ?string $expected): void
    {
        $this->assertSame($expected, LegalReportCalendar::day(2026, $day));
    }

    public function test_the_calendar_is_made_once_and_keeps_what_was_changed(): void
    {
        $this->post($this->to('plan'), ['year' => 2026])->assertOk();
        // 5 annual, 2 of six months and 1 quarterly; the others are inactive or occasional.
        $this->assertSame([15, 13], [LegalReportKind::query()->count(), LegalReport::query()->count()]);

        $report = $this->report('Evaluación del control interno contable');
        $this->assertSame(['Vigencia 2025', '2026-02-28'], [$report->period, $report->due_on->toDateString()]);
        $this->putJson($this->to('update', $report), ['due_on' => '2026-02-27', 'not_applicable_reason' => ''])->assertOk();
        $this->post($this->to('plan'), ['year' => 2026])->assertOk()->assertJsonPath('message', 'El calendario de 2026 ya está completo.');
        $this->assertSame('2026-02-27', $report->refresh()->due_on->toDateString());

        $states = array_count_values(array_column($this->get($this->to('index'))->assertOk()->inertiaProps('reports'), 'state'));
        $this->assertEquals(['overdue' => 4, 'undated' => 2, 'pending' => 7], $states);
        $this->assertStringStartsWith('PK', $this->get($this->to('excel'))->assertOk()->streamedContent());
    }

    public function test_it_is_delivered_with_its_evidence(): void
    {
        $this->post($this->to('plan'), ['year' => 2026])->assertOk();
        $published = $this->report('Evaluación independiente del sistema de control interno');
        $sent = $this->report('Evaluación de la gestión por dependencias');
        $this->actingAsRole(RoleName::InternalAuditor, '300');
        $file = fn (): UploadedFile => UploadedFile::fake()->createWithContent('Informe.pdf', "%PDF-1.4\n%%EOF");

        $this->deliver($published, ['files' => [$file()]])->assertUnprocessable()->assertJsonPath('error', 'Este informe se publica: escriba la dirección donde quedó.');
        $this->deliver($published, ['url' => 'javascript:alert(1)'])->assertUnprocessable();
        $this->deliver($published, ['url' => 'https://entidad.gov.co/informe', 'done_on' => '2026-02-11'])->assertUnprocessable();
        $this->deliver($published, ['url' => 'https://entidad.gov.co/informe'])->assertOk();
        $this->deliver($sent)->assertUnprocessable()->assertJsonPath('error', 'Agregue el archivo o la dirección donde quedó.');
        $this->deliver($sent, ['files' => [$file()], 'done_on' => '2026-01-30'])->assertOk();

        $states = array_column($this->get($this->to('index'))->inertiaProps('reports'), 'state', 'id');
        $this->assertSame(['late', 'delivered'], [$states[$published->id], $states[$sent->id]]);
        $document = $sent->documents()->sole();
        $this->get(route('office.mipg.internal_audit.legal_reports.document', ['report' => $sent, 'document' => $document->id]))->assertOk();
        $this->get(route('office.mipg.internal_audit.legal_reports.document', ['report' => $published, 'document' => $document->id]))->assertNotFound();
        $this->postJson($this->to('reopen', $sent))->assertForbidden();

        $this->actingAsRole(RoleName::InternalAuditHead, '100');
        $this->deleteJson($this->to('destroy', $sent))->assertUnprocessable()->assertJsonPath('error', 'El informe ya se presentó.');
        $this->postJson($this->to('reopen', $sent))->assertOk();
        $this->assertSame([null, 0], [$sent->refresh()->done_on, $sent->documents()->count()]);
        Storage::disk('local')->assertMissing($document->path);
    }

    public function test_the_catalogue_and_the_reports_added_by_hand(): void
    {
        $kind = ['name' => 'Informe propio', 'legal_basis' => '', 'addressee' => 'Concejo', 'frequency' => 'semiannual', 'due_days' => ['01-15'], 'is_published' => false, 'notes' => '', 'is_active' => true];
        $this->postJson($this->to('store_kind'), [...$kind, 'due_days' => ['15 de enero']])->assertUnprocessable()->assertJsonValidationErrors('due_days.0');
        $this->postJson($this->to('store_kind'), $kind)->assertOk();
        $this->assertSame(['01-15', ''], LegalReportKind::sole()->due_days);

        $report = ['kind' => 1, 'period' => 'Solicitud del Concejo', 'due_on' => '2026-05-10'];
        $this->postJson($this->to('store'), $report)->assertOk();
        $this->postJson($this->to('store'), $report)->assertUnprocessable()->assertJsonPath('error', 'El calendario ya tiene ese informe para el mismo periodo.');
        $row = LegalReport::sole();
        $this->putJson($this->to('update', $row), ['due_on' => '2026-05-10', 'not_applicable_reason' => 'La retiraron'])->assertOk();
        $this->deliver($row, ['url' => 'https://entidad.gov.co'])->assertUnprocessable();
        $this->deleteJson($this->to('destroy', $row))->assertOk();
        $this->assertSame(0, LegalReport::query()->count());
    }

    private function report(string $name): LegalReport
    {
        return LegalReport::query()->whereRelation('kind', 'name', $name)->orderBy('due_on')->firstOrFail();
    }

    private function to(string $route, ?LegalReport $report = null): string
    {
        return route('office.mipg.internal_audit.legal_reports.'.$route, $report === null ? [] : ['report' => $report]);
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function deliver(LegalReport $report, array $data = []): TestResponse
    {
        return $this->post($this->to('deliver', $report), ['done_on' => '2026-02-10', 'url' => '', 'notes' => '', ...$data], ['Accept' => 'application/json']);
    }
}
