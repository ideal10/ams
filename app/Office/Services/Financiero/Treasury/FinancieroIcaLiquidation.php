<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Services\Financiero\FinancieroApiClient;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\Client\RequestException;

/**
 * Industry and Commerce Tax (ICA) liquidations live in Financiero, which
 * liquidates them and books their cash receipt. AMS only reads the ones a
 * taxpayer can still pay (for eCollect's ERP Agent lookup) and pushes the
 * electronic payment of an installment back as a cash receipt.
 */
class FinancieroIcaLiquidation
{
    public function __construct(protected FinancieroApiClient $client) {}

    /**
     * The open liquidations, each as the next installment due.
     *
     * @return array<int, array{id_industria: int, tercero: string, fiscal_year: string, issued_at: string, installment: int, installments: int, amount: float|int, total: float|int}>
     *
     * @throws RequestException
     */
    public function pending(?string $taxpayerIdentification, ?int $liquidationId = null): array
    {
        $query = array_filter([
            'tercero' => $taxpayerIdentification,
            'id_industria' => $liquidationId,
        ], fn ($value) => $value !== null && $value !== '');

        if ($query === []) {
            return [];
        }

        return $this->client->get('/ica-pending-liquidations', $query)['liquidations'] ?? [];
    }

    /**
     * Posts the payment's cash receipt. Financiero is idempotent on the
     * payment, liquidation and installment, so a retry is safe, and
     * books again after a reversal only in a later booking cycle.
     *
     * @return array{ok: bool, already_processed?: bool, already_reversed?: bool, id_recibos?: int}
     *
     * @throws RequestException
     */
    public function postVoucher(ElectronicPayment $payment, IcaPayment $icaPayment, int $bookingCycle = 0): array
    {
        return $this->client->post('/ica-electronic-payment-voucher', [
            'electronic_payment_id' => $payment->id,
            'payment_provider' => $payment->provider,
            'id_industria' => $icaPayment->financiero_liquidation_id,
            'installment' => $icaPayment->installment,
            'amount' => MoneyFactory::toWholeUnitDecimalString($payment->amount),
            'debit_account' => EntitySetting::current()->bank_account,
            'debit_account' => tenant()->bank_account,
            ...FinancieroApiClient::mainLineFields(['booking_cycle' => $bookingCycle]),
        ]);
    }
}
