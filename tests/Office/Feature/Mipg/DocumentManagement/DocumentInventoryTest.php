<?php

namespace Tests\Office\Feature\Mipg\DocumentManagement;

use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\RetentionAlert;
use App\Office\Models\Mipg\DocumentManagement\ArchiveFile;
use App\Office\Models\OfficeUser;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileSearch;
use App\Office\Services\Mipg\DocumentManagement\DocumentInventory;
use App\Office\Services\Mipg\DocumentManagement\InventoryRow;
use App\Office\Services\Mipg\DocumentManagement\InventorySpreadsheet;
use Illuminate\Support\Facades\Storage;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\BuildsArchive;
use Tests\Office\Feature\Mipg\DocumentManagement\Concerns\FakesOrganization;
use Tests\TenantTestCase;

/**
 * Two files closed on 2026-03-10, kept two years in their office and three in
 * the central archive, where the second one already is, and an open one.
 */
class DocumentInventoryTest extends TenantTestCase
{
    use BuildsArchive, FakesOrganization;

    private const string ROUTE = 'office.mipg.document_management.inventory.';

    private OfficeUser $luis;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('local');
        $this->startOfArchive();
        $this->luis = $this->clerk();
        $this->currentSchedule(from: '2026-01-01');
        $writer = $this->writerOf($this->luis);

        foreach ([1, 2, 3] as $number) {
            $file = $writer->create($this->fileForm(['subject' => "Contrato {$number}"]));
            $writer->addDocuments($file, [self::paper(), self::electronic()]);

            if ($number < 3) {
                $writer->close($file, $file->retention_series_id, '2026-03-10');
            }
        }

        ArchiveFile::query()->where('number', '2026-00002')->update(['stage' => ArchiveStage::Central]);
    }

    public function test_the_alerts_count_the_closed_files_whose_years_are_over(): void
    {
        foreach (['2028-03-09' => [0, 0], '2028-03-10' => [1, 0], '2031-03-10' => [1, 1]] as $day => [$transfer, $dispose]) {
            $this->travelTo("{$day} 15:00:00");
            $this->assertSame(['transfer' => $transfer, 'dispose' => $dispose], $this->inventoryOf($this->luis)->alerts(), $day);
        }

        $numbers = fn (RetentionAlert $alert): array => array_column($this->inventoryOf($this->luis)->all(new ArchiveFileSearch, $alert), 'number');
        $this->assertSame([['2026-00001'], ['2026-00002']], [$numbers(RetentionAlert::Transfer), $numbers(RetentionAlert::Dispose)]);

        $this->actingAs($this->luis, 'office')->get(route(self::ROUTE.'index', ['alert' => 'dispose']))->assertOk()
            ->assertInertia(fn ($page) => $page->where('files.total', 1)->where('files.rows.0.number', '2026-00002')->where('filters.alert', 'dispose')->where('alerts.transfer', 1));
    }

    public function test_eliminated_files_are_only_listed_when_asked_for(): void
    {
        ArchiveFile::query()->where('number', '2026-00001')->update(['status' => 'eliminated']);
        $inventory = $this->inventoryOf($this->luis);

        $this->assertSame(2, $inventory->search(new ArchiveFileSearch, null, 1)['total']);
        $this->assertSame(['2026-00001'], array_column($inventory->all(ArchiveFileSearch::fromInput(['status' => 'eliminated']), null), 'number'));
    }

    public function test_another_dependency_sees_none_of_it(): void
    {
        $this->travelTo('2031-03-10 15:00:00');
        $inventory = $this->inventoryOf($this->clerk('100'));

        $this->assertSame(0, $inventory->search(new ArchiveFileSearch, null, 1)['total']);
        $this->assertSame(['transfer' => 0, 'dispose' => 0], $inventory->alerts());
    }

    public function test_a_row_carries_folios_extreme_dates_and_electronic_documents(): void
    {
        $files = $this->inventoryOf($this->luis)->all(new ArchiveFileSearch, null);
        $row = InventoryRow::of($files[0]);

        $this->assertSame(['2026-00001', '110-05.01', '2026-02-10', '2026-03-01', 3], [$row->number, $row->code, $row->from, $row->to, $row->folios]);
        $this->assertSame(['Híbrido', '1 documento electrónico (1 KB)'], [$row->support, $row->notes]);
        $this->assertSame(['files' => 3, 'folios' => 9, 'electronic' => 3], array_intersect_key(InventoryRow::bySeries($files)['110-05.01'], array_flip(['files', 'folios', 'electronic'])));
    }

    public function test_it_is_printed_and_exported(): void
    {
        ArchiveFile::query()->where('number', '2026-00003')->update(['subject' => '=1+1']);
        $sheet = InventorySpreadsheet::build($this->inventoryOf($this->luis)->all(new ArchiveFileSearch, null), 'Inventario general')->getActiveSheet();
        $this->assertSame(['2026-00001', 3, '10/02/2026', '=1+1'], [$sheet->getCell('B5')->getValue(), $sheet->getCell('K5')->getValue(), $sheet->getCell('G5')->getFormattedValue(), $sheet->getCell('F7')->getFormattedValue()]);

        $this->actingAs($this->luis, 'office');
        $this->get(route(self::ROUTE.'pdf'))->assertOk()->assertHeader('Content-Type', 'application/pdf');
        $this->get(route(self::ROUTE.'excel', ['alert' => 'transfer']))->assertOk()->assertDownload('inventario_documental.xlsx');
    }

    private function inventoryOf(OfficeUser $user): DocumentInventory
    {
        return new DocumentInventory($this->catalogOf($user));
    }
}
