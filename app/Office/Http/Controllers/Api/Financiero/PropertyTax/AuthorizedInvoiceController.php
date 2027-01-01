<?php

namespace App\Office\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Financiero\Bridge\Inbound\AuthorizedInvoices;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthorizedInvoiceController extends Controller
{
    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService,
        private AuthorizedInvoices $invoices,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        if (Contract::isSpokenBy($request)) {
            return $this->invoices->create($request)->toResponse();
        }

        $validated = $request->validate([
            'account_statement_consecutive' => 'required|integer|exists:property_tax_account_statements,consecutive',
            'assessment_ids' => 'nullable|array',
            'assessment_ids.*' => 'string',
        ]);

        $accountStatement = AccountStatement::where('consecutive', $validated['account_statement_consecutive'])->firstOrFail();

        $authorizedInvoice = $this->documentService->generateAuthorizedInvoiceFromAccountStatement(
            $accountStatement,
            $validated['assessment_ids'] ?? null,
        );

        return response()->json($authorizedInvoice, 201);
    }
}
