<?php

namespace App\Private\Http\Controllers\Treasury\PropertyTax;

use App\Http\Controllers\Controller;
use App\Private\Enums\Treasury\TransactionStatus;
use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Services\Treasury\EcollectAgentAgreementInstallmentLookupService;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The Financiero property tax agreement installments paid through eCollect's
 * ERP Agent (service code `04`). AMS only records these payments, so this
 * list is what staff work from to book each one as an abono in Financiero.
 */
class AgreementInstallmentPaymentController extends Controller
{
    public function index(Request $request): Response
    {
        $agreement = $request->string('agreement')->trim()->toString();

        $payments = ElectronicPayment::query()
            ->where('external_reference', 'like', EcollectAgentAgreementInstallmentLookupService::EXTERNAL_REFERENCE_PREFIX.'%')
            ->where('status', TransactionStatus::SUCCEEDED)
            ->when(ctype_digit($agreement), fn (Builder $query) => $query->where(
                'external_reference',
                'like',
                EcollectAgentAgreementInstallmentLookupService::EXTERNAL_REFERENCE_PREFIX.(int) $agreement.':%',
            ))
            ->when($request->date('from'), fn (Builder $query, $from) => $query->where('processed_at', '>=', $from->startOfDay()))
            ->when($request->date('to'), fn (Builder $query, $to) => $query->where('processed_at', '<=', $to->endOfDay()))
            ->orderByDesc('processed_at')
            ->paginate(15)
            ->withQueryString()
            ->through(fn (ElectronicPayment $payment) => $this->toRow($payment));

        return Inertia::render('treasury/agreement-installment-payments/Index', [
            'payments' => $payments,
        ]);
    }

    /**
     * @return array{id: string, paid_at: ?string, ticket: ?string, agreement: ?int, installment: ?int, installments: ?int, taxpayer: ?string, cadastral_code: ?string, amount: string}
     */
    private function toRow(ElectronicPayment $payment): array
    {
        $installment = collect($payment->service_data)->firstWhere('action', 'financiero_agreement_installment')['data'] ?? [];

        preg_match('/:(\d+):installment:(\d+)$/', (string) $payment->external_reference, $reference);

        return [
            'id' => $payment->id,
            'paid_at' => $payment->processed_at?->toIso8601String(),
            'ticket' => $payment->service_transaction_id,
            'agreement' => isset($reference[1]) ? (int) $reference[1] : null,
            'installment' => isset($reference[2]) ? (int) $reference[2] : null,
            'installments' => isset($installment['installments']) ? (int) $installment['installments'] : null,
            'taxpayer' => $installment['tercero'] ?? null,
            'cadastral_code' => $installment['codcatastral'] ?? null,
            'amount' => MoneyFactory::toDecimalString($payment->amount),
        ];
    }
}
