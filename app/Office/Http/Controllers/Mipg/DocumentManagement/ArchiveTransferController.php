<?php

namespace App\Office\Http\Controllers\Mipg\DocumentManagement;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveTransferStatus;
use App\Office\Enums\Mipg\DocumentManagement\TransferKind;
use App\Office\Http\Requests\Mipg\DocumentManagement\ArchiveTransferReceiptRequest;
use App\Office\Services\Mipg\DocumentManagement\ArchiveAccess;
use App\Office\Services\Mipg\DocumentManagement\ArchiveFileCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLocationTree;
use App\Office\Services\Mipg\DocumentManagement\ArchivePdf;
use App\Office\Services\Mipg\DocumentManagement\ArchiveSetup;
use App\Office\Services\Mipg\DocumentManagement\ArchiveTransferCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchiveTransferWriter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * Gestión documental > Transferencias: the files whose years are over go to
 * the central archive, and from there to the historical one.
 */
class ArchiveTransferController extends Controller
{
    private const array NEEDS = [ArchiveSetup::SCHEDULE, ArchiveSetup::CENTRAL_PLACES];

    public function index(Request $request, ArchiveTransferCatalog $transfers, ArchiveSetup $setup): Response
    {
        $status = ArchiveTransferStatus::tryFrom($request->string('status')->toString());
        $kind = TransferKind::tryFrom($request->string('kind')->toString());

        return Inertia::render('mipg/document-management/transfers/Index', [
            'transfers' => $transfers->search($status, $kind, $request->integer('page', 1)),
            'filters' => ['status' => $status->value ?? '', 'kind' => $kind->value ?? ''],
            'options' => ['statuses' => ArchiveTransferStatus::labels(), 'kinds' => TransferKind::labels()],
            'notices' => $setup->missing(self::NEEDS, $request->user()),
        ]);
    }

    public function create(Request $request, ArchiveAccess $access, ArchiveSetup $setup): Response
    {
        return Inertia::render('mipg/document-management/transfers/Create', [
            'kinds' => $access->isKeeper ? TransferKind::labels() : [TransferKind::Primary->value => TransferKind::Primary->label()],
            'notices' => $setup->missing(self::NEEDS, $request->user()),
            'accessNotice' => $access->notice(),
        ]);
    }

    /**
     * The dependencies with files to transfer, and the files of the chosen one.
     */
    public function candidates(Request $request, ArchiveTransferCatalog $transfers, ArchiveFileCatalog $files): JsonResponse
    {
        $kind = TransferKind::tryFrom($request->string('kind')->toString()) ?? TransferKind::Primary;

        return response()->json([
            'dependencies' => $transfers->waiting($kind),
            'files' => $request->filled('dependency') ? $files->rows($transfers->candidates($kind, $request->integer('dependency'))->get()) : [],
        ]);
    }

    public function store(Request $request, ArchiveTransferWriter $writer): JsonResponse
    {
        $data = $request->validate([
            'kind' => ['required', Rule::enum(TransferKind::class)], 'dependency' => ['required', 'integer'], 'notes' => ['nullable', 'string', 'max:500'], 'files' => ['required', 'array'], 'files.*' => ['string', 'max:12'],
        ], attributes: ['kind' => 'tipo', 'dependency' => 'dependencia', 'notes' => 'observaciones', 'files' => 'expedientes']);
        $transfer = $writer->send(TransferKind::from($data['kind']), (int) $data['dependency'], array_values($data['files']), $data['notes'] ?? '');

        return response()->json(['message' => 'Transferencia enviada.', 'id' => $transfer->number]);
    }

    public function show(string $transfer, ArchiveAccess $access, ArchiveTransferCatalog $transfers, ArchiveLocationTree $locations): Response
    {
        $found = $transfers->find($transfer);
        $isPending = $found->status === ArchiveTransferStatus::Sent;

        return Inertia::render('mipg/document-management/transfers/Show', [
            'transfer' => $transfers->detail($found),
            'canReceive' => $isPending && $access->isKeeper,
            'canAnnul' => $isPending && $transfers->sends($found->kind, $found->dependency_code),
            'locations' => $isPending && $access->isKeeper ? array_values(array_filter($locations->active(), fn (array $place): bool => $place['archive'] === 'central')) : [],
        ]);
    }

    public function receive(ArchiveTransferReceiptRequest $request, string $transfer, ArchiveTransferCatalog $transfers, ArchiveTransferWriter $writer): JsonResponse
    {
        $writer->receive($transfers->find($transfer), $request->answers(), $request->validated('note') ?? '');

        return response()->json(['message' => 'Transferencia recibida.']);
    }

    public function annul(Request $request, string $transfer, ArchiveTransferCatalog $transfers, ArchiveTransferWriter $writer): JsonResponse
    {
        $writer->annul($transfers->find($transfer), $request->validate(['reason' => ['required', 'string', 'max:300']], attributes: ['reason' => 'motivo'])['reason']);

        return response()->json(['message' => 'Transferencia anulada.']);
    }

    /** The record that both parts sign. */
    public function record(string $transfer, ArchiveTransferCatalog $transfers): PdfBuilder
    {
        return ArchivePdf::make('transfer', ['transfer' => $this->printable($transfer, $transfers)], "acta_transferencia_{$transfer}.pdf");
    }

    /** Without the files that were returned. */
    public function inventory(string $transfer, ArchiveTransferCatalog $transfers): PdfBuilder
    {
        $found = $this->printable($transfer, $transfers);

        return ArchivePdf::make('inventory', [
            'files' => array_values(array_filter($found['files'], fn (array $file): bool => $file['is_accepted'] !== false)),
            'purpose' => "Transferencia {$found['kind_label']}",
            'panel' => ['Transferencia' => $found['number'], 'Fecha' => substr($found['finished_at'] ?: $found['sent_at'], 0, 10)],
        ], "inventario_transferencia_{$transfer}.pdf", isLandscape: true);
    }

    /**
     * @return array<string, mixed>
     */
    private function printable(string $number, ArchiveTransferCatalog $transfers): array
    {
        $transfer = $transfers->find($number);
        abort_if($transfer->status === ArchiveTransferStatus::Annulled, 404);

        return $transfers->detail($transfer);
    }
}
