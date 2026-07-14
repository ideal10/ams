<?php

namespace App\Private\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Models\Treasury\PropertyTax\AccountStatement;
use App\Private\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AuthorizedInvoiceController extends Controller
{
    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService
    ) {}

    public function store(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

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
