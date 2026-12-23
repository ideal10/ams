<?php

namespace Tests\Office\Feature\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveLoanStatus;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLoan;
use App\Office\Models\OfficeUser;
use Illuminate\Support\Facades\Storage;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\BuildsArchive;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\FakesOrganization;
use Tests\TenantTestCase;

/**
 * The paper file 2026-00001, of three folios, which LUIS (200) opened.
 */
class ArchiveLoanTest extends TenantTestCase
{
    use BuildsArchive, FakesOrganization;

    private const string ROUTE = 'office.mipg.document_management.loans.';

    private const string DAY = '2026-12-28';

    private OfficeUser $luis;

    private OfficeUser $ana;

    private ArchiveFile $file;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->startOfArchive();
        $this->luis = $this->clerk();
        $this->ana = $this->clerk('100');
        $this->currentSchedule(from: '2026-01-01');
        $this->file = $this->writerOf($this->luis)->create($this->fileForm());
        $this->writerOf($this->luis)->addDocuments($this->file, [self::paper()]);
        $this->actingAs($this->luis, 'office');
    }

    public function test_a_file_is_asked_for_handed_over_and_returned(): void
    {
        $this->postJson(route(self::ROUTE.'store'), ['file' => '2026-00001', 'borrower' => '100', 'reason' => 'Auditoría', 'due_on' => self::DAY])->assertOk()->assertJsonPath('id', '2026-00001');
        $this->assertSame(['2026-00001', 'ANA PEREZ'], [$this->lastAudit()['attributes']['file'], $this->lastAudit()['attributes']['borrower_name']]);

        $this->postJson(route(self::ROUTE.'deliver', '2026-00001'), ['due_on' => '2026-12-30'])->assertOk();
        $this->assertSame(['old' => 'requested', 'new' => 'delivered'], ['old' => $this->lastAudit()['old']['status'], 'new' => $this->lastAudit()['attributes']['status']]);
        $this->get(route('office.mipg.document_management.archive_files.show', $this->file))->assertInertia(fn ($page) => $page->where('file.lent_to', 'ANA PEREZ (hasta el 2026-12-30)'));

        $row = fn (): array => $this->loansOf($this->luis)->row(ArchiveLoan::query()->sole());
        $this->travelTo('2026-12-30 15:00:00');
        $this->assertSame(['delivered', 0], [$row()['status'], $this->loansOf($this->luis)->overdue()]);
        $this->travelTo('2026-12-31 15:00:00');
        $this->assertSame(['overdue', 3, $this->luis->name], [$row()['status'], $row()['folios'], $row()['delivered_by']]);
        $this->get(route(self::ROUTE.'index', ['status' => 'overdue']))->assertOk()->assertInertia(fn ($page) => $page->where('loans.total', 1)->where('overdue', 1));
        $this->get(route('office.mipg.document_management.inventory.index'))->assertInertia(fn ($page) => $page->where('overdueLoans', 1));

        $this->postJson(route(self::ROUTE.'receive', '2026-00001'), ['note' => 'Completo'])->assertOk();
        $this->assertSame(['returned', 'Completo', '2026-12-31 10:00'], [$row()['status'], $row()['note'], $row()['finished_at']]);
        $this->get(route('office.mipg.document_management.archive_files.show', $this->file))->assertInertia(fn ($page) => $page->where('file.lent_to', ''));
        $this->get(route(self::ROUTE.'pdf', '2026-00001'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
    }

    public function test_a_file_is_only_lent_once_at_a_time(): void
    {
        $writer = $this->loanWriterOf($this->luis);
        $first = $writer->request('2026-00001', '100', 'Auditoría', self::DAY);
        $second = $writer->request('2026-00001', '200', 'Consulta', self::DAY);
        $writer->deliver($first, self::DAY);

        $this->assertRefused('El expediente está prestado a ANA PEREZ', fn () => $writer->deliver($second, self::DAY));
        $this->assertRefused('ya tiene o ya pidió', fn () => $writer->request('2026-00001', '100', 'Otra vez', self::DAY));
        $this->assertRefused('ya cambió de estado', fn () => $writer->deliver($first, self::DAY));
    }

    public function test_only_the_files_with_paper_the_user_sees_are_offered(): void
    {
        $this->writerOf($this->luis)->create($this->fileForm(['subject' => 'Solo digital', 'support' => 'electronic']));

        $this->getJson(route(self::ROUTE.'files'))->assertOk()->assertJsonCount(1, 'files')->assertJsonPath('files.0.number', '2026-00001')->assertJsonPath('files.0.lent_until', null);
        $this->getJson(route(self::ROUTE.'files', ['search' => 'no existe']))->assertJsonCount(0, 'files');
        $this->assertSame([], $this->loansOf($this->ana)->lendable(''));

        $this->loanWriterOf($this->luis)->deliver($this->loanWriterOf($this->luis)->request('2026-00001', '200', 'Consulta', self::DAY), self::DAY);
        $this->assertSame(self::DAY, $this->loansOf($this->luis)->lendable('')[0]['lent_until']);
        $this->getJson(route(self::ROUTE.'options'))->assertOk()->assertJsonPath('own_identification', '200')->assertJsonCount(3, 'people');
    }

    public function test_another_dependency_neither_asks_for_it_nor_attends_it(): void
    {
        $loan = $this->loanWriterOf($this->luis)->request('2026-00001', '200', 'Consulta', self::DAY);

        $this->assertRefused('no existe o no tiene acceso', fn () => $this->loanWriterOf($this->ana)->request('2026-00001', '100', 'Curiosidad', self::DAY));
        $this->assertRefused('Solo quien custodia', fn () => $this->loanWriterOf($this->ana)->deliver($loan, self::DAY));
        $this->actingAs($this->ana, 'office')->postJson(route(self::ROUTE.'deliver', $loan), ['due_on' => self::DAY])->assertNotFound();
        $this->get(route(self::ROUTE.'pdf', $loan))->assertNotFound();
        $this->assertSame(0, $this->loansOf($this->ana)->search('', null, 1)['total']);
    }

    public function test_who_only_reads_the_file_asks_for_it_for_themselves(): void
    {
        $this->writerOf($this->luis)->grant($this->file, '100');

        $this->assertRefused('puede registrar el préstamo a otra persona', fn () => $this->loanWriterOf($this->ana)->request('2026-00001', '300', 'Consulta', self::DAY));
        $loan = $this->loanWriterOf($this->ana)->request('2026-00001', '100', 'Consulta', self::DAY);
        $this->assertSame([false, true], [$this->loansOf($this->ana)->row($loan)['can_attend'], $this->loansOf($this->ana)->row($loan)['is_own']]);
        $this->assertRefused('Solo quien custodia', fn () => $this->loanWriterOf($this->ana)->deliver($loan, self::DAY));
        $this->assertRefused('Solo quien pidió', fn () => $this->loanWriterOf($this->luis)->withdraw($loan, 'x'));

        $this->actingAs($this->ana, 'office')->postJson(route(self::ROUTE.'withdraw', $loan), ['reason' => 'Ya no hace falta'])->assertOk();
        $this->assertSame(['rejected', 'Ya no hace falta'], [$loan->refresh()->status->value, $loan->note]);
    }

    public function test_only_the_keeper_attends_the_central_archive(): void
    {
        $loan = $this->loanWriterOf($this->luis)->request('2026-00001', '200', 'Consulta', self::DAY);
        $this->file->update(['status' => 'closed', 'stage' => 'central']);

        $this->assertRefused('Solo quien custodia', fn () => $this->loanWriterOf($this->luis)->deliver($loan, self::DAY));
        $this->loanWriterOf($this->keeper())->deliver($loan, self::DAY);
        $this->assertSame(ArchiveLoanStatus::Delivered, $loan->refresh()->status);
    }

    public function test_a_reserved_file_is_only_lent_to_who_has_access(): void
    {
        $this->file->update(['access_level' => 'reserved', 'access_reason' => 'Ley 1712']);
        $writer = $this->loanWriterOf($this->luis);

        $this->assertRefused('primero hay que dar acceso', fn () => $writer->request('2026-00001', '100', 'Consulta', self::DAY));
        $this->writerOf($this->luis)->grant($this->file, '100');
        $this->assertSame('2026-00001', $writer->request('2026-00001', '100', 'Consulta', self::DAY)->number);
        $this->assertSame('2026-00002', $writer->request('2026-00001', '200', 'Es suyo', self::DAY)->number);
    }

    public function test_electronic_files_past_days_and_missing_data_are_refused(): void
    {
        $writer = $this->loanWriterOf($this->luis);

        $this->assertRefused('hoy o después', fn () => $writer->request('2026-00001', '200', 'Consulta', '2026-12-21'));
        $this->assertRefused('El funcionario no existe', fn () => $writer->request('2026-00001', '999', 'Consulta', self::DAY));
        $this->postJson(route(self::ROUTE.'store'), ['file' => '2026-00001', 'borrower' => '200', 'due_on' => self::DAY])->assertUnprocessable()->assertJsonValidationErrors('reason');
        $this->file->update(['support' => 'electronic']);
        $this->assertRefused('documentos en papel', fn () => $writer->request('2026-00001', '200', 'Consulta', self::DAY));

        $this->financieroGoesDown();
        $this->assertRefused('Financiero no responde', fn () => $writer->request('2026-00001', '200', 'Consulta', self::DAY));
    }

    public function test_the_search_finds_by_number_subject_and_person(): void
    {
        $this->loanWriterOf($this->luis)->request('2026-00001', '100', 'Auditoría', self::DAY);
        $total = fn (string $text, ?ArchiveLoanStatus $status = null): int => $this->loansOf($this->luis)->search($text, $status, 1)['total'];

        $this->assertSame([1, 1, 1, 0], [$total('2026-00001'), $total('contrato 15'), $total('ana'), $total('%_%')]);
        $this->assertSame([1, 0, 0], [$total('', ArchiveLoanStatus::Requested), $total('', ArchiveLoanStatus::Delivered), $total('', ArchiveLoanStatus::Overdue)]);
    }
}
