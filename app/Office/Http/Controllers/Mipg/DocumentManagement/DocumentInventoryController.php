<?php

namespace App\Office\Http\Controllers\Mipg\DocumentManagement;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveFileStatus;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveStage;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveSupport;
use App\Office\Enums\Mipg\DocumentManagement\RetentionAlert;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileSearch;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLoanCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchivePdf;
use App\Office\Services\Mipg\DocumentManagement\ArchiveSetup;
use App\Office\Services\Mipg\DocumentManagement\ArchiveSpreadsheet;
use App\Office\Services\Mipg\DocumentManagement\DocumentInventory;
use App\Office\Services\Mipg\DocumentManagement\InventorySpreadsheet;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\PdfBuilder;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gestión documental > Inventario documental: the files by office and series,
 * and the ones whose retention asks for something.
 */
class DocumentInventoryController extends Controller
{
    public function index(Request $request, ArchiveFileCatalog $catalog, DocumentInventory $inventory, ArchiveLoanCatalog $loans, ArchiveSetup $setup): Response
    {
        $search = ArchiveFileSearch::fromInput($request->query());
        $alert = $this->alert($request);

        return Inertia::render('mipg/document-management/inventory/Index', [
            'files' => $inventory->search($search, $alert, $request->integer('page', 1)),
            'filters' => [...$search->toArray(), 'alert' => $alert->value ?? ''],
            'options' => [
                'dependencies' => $catalog->dependencies(), 'statuses' => ArchiveFileStatus::labels(), 'stages' => ArchiveStage::labels(), 'supports' => ArchiveSupport::labels(), 'alerts' => RetentionAlert::labels(),
            ],
            'alerts' => $inventory->alerts(),
            'printLimit' => ArchivePdf::MAX_FILES,
            'overdueLoans' => $loans->overdue(),
            'notices' => $setup->missing([ArchiveSetup::SCHEDULE], $request->user()),
        ]);
    }

    /** With the filters of the screen in the query. */
    public function pdf(Request $request, DocumentInventory $inventory): PdfBuilder
    {
        $search = ArchiveFileSearch::fromInput($request->query());
        abort_if($inventory->search($search, $this->alert($request), 1)['total'] > ArchivePdf::MAX_FILES, 422, 'Son demasiados expedientes para un PDF: use los filtros o el Excel.');

        return ArchivePdf::make('inventory', [
            'files' => $inventory->all($search, $this->alert($request)),
            'purpose' => $this->purpose($request),
            'panel' => ['Fecha' => ArchiveClock::today()],
        ], 'inventario_documental.pdf', isLandscape: true);
    }

    public function excel(Request $request, DocumentInventory $inventory): StreamedResponse
    {
        return ArchiveSpreadsheet::download(
            InventorySpreadsheet::build($inventory->all(ArchiveFileSearch::fromInput($request->query()), $this->alert($request)), $this->purpose($request)),
            'inventario_documental.xlsx',
        );
    }

    private function purpose(Request $request): string
    {
        return $this->alert($request)?->label() ?? ArchiveFileSearch::fromInput($request->query())->stage?->label() ?? 'Inventario general';
    }

    private function alert(Request $request): ?RetentionAlert
    {
        return RetentionAlert::tryFrom($request->string('alert')->toString());
    }
}
