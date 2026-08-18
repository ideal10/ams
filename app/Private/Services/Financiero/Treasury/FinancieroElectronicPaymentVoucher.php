<?php

namespace App\Private\Services\Financiero\Treasury;

use App\Private\Models\Treasury\ElectronicPayment;
use App\Private\Models\Treasury\PropertyTax\Agreement;
use App\Private\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Private\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Private\Models\Treasury\PropertyTax\Invoice;
use App\Private\Services\Financiero\FinancieroApiClient;
use App\Private\Support\Money\MoneyFactory;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Non-blocking push of an electronic payment's accounting breakdown into
 * Financiero, which remains the system of record for treasury accounting
 * entries. AMS's electronic-payment path creates its own
 * `property_tax_invoices` row with no Financiero write-back, so — unlike
 * `FinancieroForgivenessVoucher`, which references an existing Financiero
 * record — this payload is self-contained: Financiero has nothing to look
 * up by legacy ID for an AMS-originated payment.
 */
class FinancieroElectronicPaymentVoucher
{
    public function post(ElectronicPayment $payment): void
    {
        $payable = $payment->payable;

        if (! $payable instanceof Invoice && ! $payable instanceof AuthorizedInvoice && ! $payable instanceof Agreement) {
            return;
        }

        try {
            app(FinancieroApiClient::class)->post('/electronic-payment-voucher', $this->buildPayload($payment, $payable));
        } catch (Throwable $e) {
            Log::error('FinancieroElectronicPaymentVoucher post exception: '.$e->getMessage());
        }
    }

    /**
     * @param  Invoice|AuthorizedInvoice|Agreement  $payable
     * @return array<string, mixed>
     */
    private function buildPayload(ElectronicPayment $payment, mixed $payable): array
    {
        $property = $payable->property;

        return [
            'electronic_payment_id' => $payment->id,
            'payable_type' => match ($payable::class) {
                Invoice::class => 'invoice',
                AuthorizedInvoice::class => 'authorized_invoice',
                Agreement::class => 'agreement',
            },
            'payable_consecutive' => $payable->consecutive,
            'cadastral_code' => $property?->cadastral_code,
            'payer_identification' => $property?->owners()->main()->latest()->first()?->identification_number,
            'payment_provider' => $payment->service_transaction_id !== null ? 'ecollect' : null,
            'amount' => MoneyFactory::toDecimalString($payment->amount),
            'assessments' => $payable->assessments->map(fn ($assessment) => [
                'fiscal_year' => $assessment->fiscal_year,
                'details' => $assessment->details->map(fn (AssessmentDetail $detail) => [
                    'type' => $detail->type,
                    'net_value' => MoneyFactory::toDecimalString($detail->net_value ?? MoneyFactory::zero()),
                    'interest' => MoneyFactory::toDecimalString($detail->interest ?? MoneyFactory::zero()),
                    'total' => MoneyFactory::toDecimalString($detail->total),
                ])->all(),
            ])->all(),
        ];
    }
}
