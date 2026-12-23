<?php

namespace Tests\Office\Feature\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\LocationKind;
use App\Office\Enums\Mipg\DocumentManagement\TransferKind;
use App\Office\Models\Mipg\DocumentManagement\ArchiveDocument;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\Mipg\DocumentManagement\ArchiveTransfer;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLocationWriter;
use Illuminate\Support\Facades\Storage;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\BuildsArchive;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\FakesOrganization;
use Tests\TenantTestCase;

/**
 * The files 1 and 2 of HACIENDA, closed on 2026-03-10 and kept two years in
 * their office, and the file 3, open. Today is the day those years end.
 */
class ArchiveTransferTest extends TenantTestCase
{
    use BuildsArchive, FakesOrganization;

    private const string ROUTE = 'office.mipg.document_management.transfers.';

    private const string ONE = '2026-00001';

    private const string TWO = '2026-00002';

    private OfficeUser $luis;

    private OfficeUser $keeper;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->startOfArchive();
        $this->luis = $this->clerk();
        $this->keeper = $this->keeper();
        $this->currentSchedule(from: '2026-01-01');
        $writer = $this->writerOf($this->luis);

        foreach ([1, 2, 3] as $number) {
            $file = $writer->create($this->fileForm(['subject' => "Contrato {$number}"]));
            $writer->addDocuments($file, [self::paper(), self::electronic()]);

            if ($number < 3) {
                $writer->close($file, $file->retention_series_id, '2026-03-10');
            }
        }

        $this->travelTo('2028-03-10 15:00:00');
        $this->actingAs($this->luis, 'office');
    }

    public function test_the_accepted_files_change_archive_and_the_returned_ones_stay(): void
    {
        $this->postJson(route(self::ROUTE.'store'), ['kind' => 'primary', 'dependency' => 2, 'files' => [self::ONE, self::TWO], 'notes' => 'Caja única'])->assertOk()->assertJsonPath('id', '2028-00001');
        $this->assertSame([self::ONE.' · 110-05.01 · Contrato 1', self::TWO.' · 110-05.01 · Contrato 2'], $this->lastAudit()['attributes']['files']);

        $box = app(ArchiveLocationWriter::class)->create(ArchiveStage::Central, LocationKind::Box, null, '7', '');
        $this->actingAs($this->keeper, 'office')->postJson(route(self::ROUTE.'receive', '2028-00001'), ['note' => 'Recibido', 'answers' => [
            ['file' => self::ONE, 'is_accepted' => true, 'location_id' => $box->id, 'folder' => '4'],
            ['file' => self::TWO, 'is_accepted' => false, 'reason' => 'Sin foliar'],
        ]])->assertOk();
        $this->assertSame([self::ONE.': aceptado, Caja 7, carpeta 4', self::TWO.': devuelto, Sin foliar'], $this->lastAudit()['attributes']['files']);

        $row = $this->catalogOf($this->luis)->row($this->catalogOf($this->luis)->find(self::ONE));
        $this->assertSame(['central', '7', '4', 'closed'], [$row['stage'], $row['box'], $row['folder'], $row['status']]);
        $this->assertSame(ArchiveStage::Management, $this->file(self::TWO)->stage);
        $this->actingAs($this->luis, 'office')->get(route(self::ROUTE.'show', '2028-00001'))->assertOk()->assertInertia(fn ($page) => $page
            ->where('transfer.status', 'received')->where('transfer.items_count', 2)->where('transfer.accepted_count', 1)->where('transfer.hidden', 0)
            ->where('transfer.files.0.is_accepted', true)->where('transfer.files.1.is_accepted', false)->where('transfer.files.1.reason', 'Sin foliar')->where('canReceive', false)->where('canAnnul', false));
        $this->getJson(route(self::ROUTE.'candidates', ['kind' => 'primary', 'dependency' => 2]))->assertJsonCount(1, 'files')->assertJsonPath('files.0.number', self::TWO);

        foreach (['record', 'inventory'] as $print) {
            $this->get(route(self::ROUTE.$print, '2028-00001'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        }
    }

    public function test_only_closed_files_whose_years_are_over_are_sent(): void
    {
        $this->assertSame([['code' => 2, 'name' => 'HACIENDA', 'files' => 2]], $this->transfersOf($this->luis)->waiting(TransferKind::Primary));
        $this->assertRefused('no se puede transferir', fn () => $this->send(['2026-00003']));
        $this->assertRefused('por lo menos un expediente', fn () => $this->send([]));
        $this->assertRefused('no existe', fn () => $this->send(['2026-00009']));
        $this->assertRefused('hasta 500 expedientes', fn () => $this->send(array_map(fn (int $sequence): string => ArchiveFile::numberOf(2026, $sequence), range(1, 501))));

        $this->travelTo('2028-03-09 15:00:00');
        $this->assertSame([], $this->transfersOf($this->luis)->waiting(TransferKind::Primary));
        $this->assertRefused('no se puede transferir', fn () => $this->send([self::ONE]));
    }

    public function test_another_dependency_neither_sends_nor_sees_them(): void
    {
        $transfer = $this->transferWriterOf($this->luis)->send(TransferKind::Primary, 2, [self::ONE], '');
        $ana = $this->clerk('100');

        $this->assertRefused('no se puede transferir', fn () => $this->transferWriterOf($ana)->send(TransferKind::Primary, 2, [self::TWO], ''));
        $this->assertRefused('No puede anular', fn () => $this->transferWriterOf($ana)->annul($transfer, 'Porque sí'));
        $this->assertRefused('Solo el encargado', fn () => $this->transferWriterOf($this->luis)->receive($transfer, [], ''));
        $this->actingAs($ana, 'office')->get(route(self::ROUTE.'show', $transfer))->assertNotFound();
        $this->get(route(self::ROUTE.'record', $transfer))->assertNotFound();
        $this->get(route(self::ROUTE.'index'))->assertInertia(fn ($page) => $page->where('transfers.total', 0));
    }

    public function test_a_file_on_its_way_is_not_reopened_moved_lent_or_sent_again(): void
    {
        $loans = $this->loanWriterOf($this->luis);
        $loan = $loans->request(self::ONE, '200', 'Consulta', '2028-04-01');
        $transfer = $this->send([self::ONE]);
        $file = $this->file(self::ONE);

        $this->assertRefused('está en la transferencia 2028-00001', fn () => $this->send([self::ONE]));
        $this->assertRefused('está en la transferencia', fn () => $this->writerOf($this->luis)->reopen($file, 'Falta uno'));
        $this->assertRefused('está en la transferencia', fn () => $this->writerOf($this->luis)->locate($file, null, '8'));
        $this->assertRefused('está en la transferencia', fn () => $loans->deliver($loan, '2028-04-01'));

        $this->postJson(route(self::ROUTE.'annul', $transfer), ['reason' => 'Falta la hoja de control'])->assertOk();
        $this->assertSame(['annulled', 'Falta la hoja de control'], [$this->lastAudit()['attributes']['status'], $this->lastAudit()['attributes']['finishing_note']]);
        $this->get(route(self::ROUTE.'record', $transfer))->assertNotFound();
        $this->assertRefused('ya fue recibida o anulada', fn () => $this->transferWriterOf($this->luis)->annul($transfer, 'x'));
        $loans->deliver($loan, '2028-04-01');
        $this->assertRefused('está prestado', fn () => $this->send([self::ONE]));
    }

    public function test_a_changed_electronic_document_stops_it(): void
    {
        $document = ArchiveDocument::query()->where('path', '!=', '')->where('archive_file_id', $this->file(self::ONE)->id)->sole();
        Storage::disk('local')->put($document->path, 'otra cosa');

        $this->assertRefused('cambió desde que se cargó', fn () => $this->send([self::ONE]));
    }

    public function test_every_file_needs_an_answer_and_one_is_accepted(): void
    {
        $transfer = $this->send([self::ONE, self::TWO]);
        $receive = fn (array $answers) => fn () => $this->transferWriterOf($this->keeper)->receive($transfer, $answers, '');

        $this->assertRefused('Falta decir', $receive([self::ONE => self::accepted()]));
        $this->assertRefused('por qué se devuelve', $receive([self::ONE => self::accepted(), self::TWO => self::returned('')]));
        $this->assertRefused('anule la transferencia', $receive([self::ONE => self::returned('No'), self::TWO => self::returned('No')]));
        $office = app(ArchiveLocationWriter::class)->create(ArchiveStage::Management, LocationKind::Box, null, '7', '');
        $this->assertRefused('es de otro archivo', $receive([self::ONE => self::accepted($office->id), self::TWO => self::accepted()]));
        $this->assertSame(ArchiveStage::Management, $this->file(self::ONE)->stage, 'Nothing is left half done.');
    }

    public function test_the_keeper_sends_what_is_kept_for_good_to_the_historical_archive(): void
    {
        ArchiveFile::query()->where('status', 'closed')->update(['stage' => 'central']);
        ArchiveFile::query()->where('number', self::TWO)->update(['disposition' => 'E']);
        $this->travelTo('2031-03-10 15:00:00');

        $this->assertSame([], $this->transfersOf($this->luis)->waiting(TransferKind::Secondary), 'The office does not send them.');
        $this->assertSame(0, $this->transfersOf($this->luis)->candidates(TransferKind::Secondary, 2)->count());
        $this->assertSame([self::ONE], $this->transfersOf($this->keeper)->candidates(TransferKind::Secondary, 2)->pluck('number')->all());
        $writer = $this->transferWriterOf($this->keeper);
        $writer->receive($writer->send(TransferKind::Secondary, 2, [self::ONE], ''), [self::ONE => self::accepted()], '');
        $this->assertSame(ArchiveStage::Historical, $this->file(self::ONE)->stage);
    }

    public function test_a_series_without_years_in_central_goes_to_its_final_disposition(): void
    {
        ArchiveFile::query()->where('number', self::ONE)->update(['central_years' => 0, 'central_until' => '2028-03-10']);

        $this->assertSame([self::TWO], $this->transfersOf($this->luis)->candidates(TransferKind::Primary, 2)->pluck('number')->all());
        $this->assertSame([self::ONE], $this->transfersOf($this->keeper)->candidates(TransferKind::Secondary, 2)->pluck('number')->all());
    }

    public function test_only_the_keeper_is_offered_the_secondary_transfer(): void
    {
        $this->get(route(self::ROUTE.'create'))->assertOk()->assertInertia(fn ($page) => $page->has('kinds', 1)->has('kinds.primary'));
        $this->actingAs($this->keeper, 'office')->get(route(self::ROUTE.'create'))->assertInertia(fn ($page) => $page->has('kinds', 2));
    }

    public function test_a_reserved_file_is_counted_but_not_shown_to_a_colleague(): void
    {
        $transfer = $this->send([self::ONE, self::TWO]);
        $this->file(self::TWO)->update(['access_level' => 'reserved']);

        $detail = $this->transfersOf($this->clerk('300'))->detail($this->transfersOf($this->clerk('300'))->find($transfer->number));

        $this->assertSame([1, [self::ONE]], [$detail['hidden'], array_column($detail['files'], 'number')]);
    }

    /**
     * @param  list<string>  $files
     */
    private function send(array $files): ArchiveTransfer
    {
        return $this->transferWriterOf($this->luis)->send(TransferKind::Primary, 2, $files, '');
    }

    private function file(string $number): ArchiveFile
    {
        return ArchiveFile::query()->where('number', $number)->sole();
    }

    /**
     * @return array{is_accepted: bool, reason: string, location_id: string|null, folder: string}
     */
    private static function accepted(?string $location = null): array
    {
        return ['is_accepted' => true, 'reason' => '', 'location_id' => $location, 'folder' => ''];
    }

    /**
     * @return array{is_accepted: bool, reason: string, location_id: string|null, folder: string}
     */
    private static function returned(string $reason): array
    {
        return ['is_accepted' => false, 'reason' => $reason, 'location_id' => null, 'folder' => ''];
    }
}
