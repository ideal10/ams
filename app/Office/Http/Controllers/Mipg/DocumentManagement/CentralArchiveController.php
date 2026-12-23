<?php

namespace App\Office\Http\Controllers\Mipg\DocumentManagement;

use App\Http\Controllers\Controller;
use App\Office\Models\Mipg\DocumentManagement\ArchiveLocation;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLocationTree;
use App\Office\Services\Mipg\DocumentManagement\ArchivePdf;
use App\Office\Services\Mipg\DocumentManagement\ArchiveSetup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * Gestión documental > Archivo central: what is in each place, with its
 * label. Everybody sees the files `ArchiveAccess` lets them.
 */
class CentralArchiveController extends Controller
{
    public function index(Request $request, ArchiveFileCatalog $catalog, ArchiveSetup $setup): Response
    {
        return Inertia::render('mipg/document-management/central-archive/Index', [
            'places' => $catalog->occupiedPlaces(),
            'withoutPlace' => $catalog->withoutPlace(),
            'notices' => $setup->missing([ArchiveSetup::SCHEDULE, ArchiveSetup::OFFICE_PLACES, ArchiveSetup::CENTRAL_PLACES], $request->user()),
        ]);
    }

    /** The files kept in a place. */
    public function files(ArchiveLocation $location, ArchiveFileCatalog $catalog): JsonResponse
    {
        return response()->json(['files' => $catalog->keptIn($location->id)]);
    }

    public function label(ArchiveLocation $location, ArchiveFileCatalog $catalog, ArchiveLocationTree $locations): PdfBuilder
    {
        $files = $catalog->keptIn($location->id);
        abort_if($files === [], 404);

        return ArchivePdf::make('label', ['files' => $files, 'box' => $locations->path($location->id)], "rotulo_ubicacion_{$location->number}.pdf");
    }
}
