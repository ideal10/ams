<?php

namespace App\Office\Http\Controllers\Mipg\DocumentManagement;

use App\Http\Controllers\Controller;
use App\Office\Enums\Mipg\DocumentManagement\ArchiveLoanStatus;
use App\Office\Services\Mipg\DocumentManagement\ArchiveAccess;
use App\Office\Services\Mipg\DocumentManagement\ArchiveClock;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLoanCatalog;
use App\Office\Services\Mipg\DocumentManagement\ArchiveLoanWriter;
use App\Office\Services\Mipg\DocumentManagement\ArchivePdf;
use App\Office\Services\Financiero\FinancieroOrganization;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\LaravelPdf\PdfBuilder;

/**
 * Gestión documental > Préstamos: who has each paper file.
 */
class ArchiveLoanController extends Controller
{
    /** `file` opens the window that asks for that one: its own page links here. */
    public function index(Request $request, ArchiveLoanCatalog $loans): Response
    {
        $search = $request->string('search')->trim()->toString();
        $status = ArchiveLoanStatus::tryFrom($request->string('status')->toString());

        return Inertia::render('mipg/document-management/loans/Index', [
            'loans' => $loans->search($search, $status, $request->integer('page', 1)),
            'filters' => ['search' => $search, 'status' => $status->value ?? ''],
            'statuses' => ArchiveLoanStatus::labels(),
            'overdue' => $loans->overdue(),
            'file' => $request->string('file')->toString(),
        ]);
    }

    /** What the window that asks for a file offers. */
    public function options(ArchiveAccess $access, FinancieroOrganization $organization): JsonResponse
    {
        $people = $organization->people();

        return response()->json([
            'today' => ArchiveClock::today(),
            'own_identification' => isset($people[$access->document]) ? $access->document : '',
            'people' => array_map(fn (int|string $number, string $name): array => ['identification_number' => (string) $number, 'name' => $name], array_keys($people), $people),
        ]);
    }

    /** The files that may be asked for. */
    public function files(Request $request, ArchiveLoanCatalog $loans): JsonResponse
    {
        return response()->json(['files' => $loans->lendable($request->string('search')->trim()->toString())]);
    }

    public function store(Request $request, ArchiveLoanWriter $writer): JsonResponse
    {
        $data = $request->validate([
            'file' => ['required', 'string', 'max:12'], 'borrower' => ['required', 'string', 'max:50'], 'reason' => ['required', 'string', 'max:300'], 'due_on' => ['required', 'date_format:Y-m-d'],
        ], attributes: ['file' => 'expediente', 'borrower' => 'funcionario', 'reason' => 'motivo', 'due_on' => 'fecha de devolución']);
        $loan = $writer->request($data['file'], $data['borrower'], $data['reason'], $data['due_on']);

        return response()->json(['message' => 'Préstamo solicitado.', 'id' => $loan->number]);
    }

    public function deliver(Request $request, string $loan, ArchiveLoanCatalog $loans, ArchiveLoanWriter $writer): JsonResponse
    {
        $writer->deliver($loans->find($loan), $request->validate(['due_on' => ['required', 'date_format:Y-m-d']], attributes: ['due_on' => 'fecha de devolución'])['due_on']);

        return response()->json(['message' => 'Expediente entregado.']);
    }

    public function receive(Request $request, string $loan, ArchiveLoanCatalog $loans, ArchiveLoanWriter $writer): JsonResponse
    {
        $writer->receive($loans->find($loan), $request->validate(['note' => ['nullable', 'string', 'max:300']], attributes: ['note' => 'nota'])['note'] ?? '');

        return response()->json(['message' => 'Devolución registrada.']);
    }

    public function reject(Request $request, string $loan, ArchiveLoanCatalog $loans, ArchiveLoanWriter $writer): JsonResponse
    {
        $writer->reject($loans->find($loan), $this->reason($request));

        return response()->json(['message' => 'Solicitud rechazada.']);
    }

    /** Who asked for it no longer needs it. */
    public function withdraw(Request $request, string $loan, ArchiveLoanCatalog $loans, ArchiveLoanWriter $writer): JsonResponse
    {
        $writer->withdraw($loans->find($loan), $this->reason($request));

        return response()->json(['message' => 'Solicitud retirada.']);
    }

    public function pdf(string $loan, ArchiveLoanCatalog $loans): PdfBuilder
    {
        return ArchivePdf::make('loan', ['loan' => $loans->row($loans->find($loan))], "prestamo_{$loan}.pdf");
    }

    private function reason(Request $request): string
    {
        return $request->validate(['reason' => ['required', 'string', 'max:300']], attributes: ['reason' => 'motivo'])['reason'];
    }
}
