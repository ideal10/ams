<?php

namespace App\Office\Http\Controllers\Api\Financiero\PropertyTax;

use App\Http\Controllers\Controller;
use App\Office\Models\Treasury\PropertyTax\AccountStatement;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Services\Financiero\Bridge\Contract;
use App\Office\Services\Treasury\PropertyTaxDocumentGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AgreementController extends Controller
{
    public function __construct(
        protected PropertyTaxDocumentGenerationService $documentService
    ) {}

    /**
     * The installments are whole pesos and add up to the agreement's total. A
     * Financiero from before the contract may send cents: each one is rounded
     * up and the last takes the difference.
     */
    public function store(Request $request): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        $speaksContract = Contract::isSpokenBy($request);

        $validated = $request->validate([
            'account_statement_consecutive' => 'required|integer|exists:property_tax_account_statements,consecutive',
            'assessment_ids' => 'nullable|array',
            'assessment_ids.*' => 'string',
            'installments' => 'required|array|min:1',
            'installments.*.due_date' => 'required|date',
            'installments.*.amount' => $speaksContract ? 'required|integer|min:1' : 'required|numeric|min:0.01',
        ]);

        $accountStatement = AccountStatement::where('consecutive', $validated['account_statement_consecutive'])->firstOrFail();

        $agreement = $this->documentService->createAgreementFromAccountStatement(
            $accountStatement,
            $validated['installments'],
            $validated['assessment_ids'] ?? null,
            roundInstallments: ! $speaksContract,
        );

        return response()->json($agreement->load('installments'), 201);
    }

    public function show(Request $request, int $consecutive): JsonResponse
    {
        $request->user()->tokenCan('property-tax:read') || abort(403);

        $agreement = Agreement::where('consecutive', $consecutive)
            ->with(['installments', 'assessments'])
            ->firstOrFail();

        return response()->json($agreement);
    }

    public function annul(Request $request, int $consecutive): JsonResponse
    {
        $request->user()->tokenCan('property-tax:write') || abort(403);

        $agreement = Agreement::where('consecutive', $consecutive)->firstOrFail();
        $agreement->annul();

        return response()->json($agreement);
    }
}
