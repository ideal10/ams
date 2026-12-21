<?php

namespace App\Office\Services\Financiero\Treasury;

use App\Office\Models\EntitySetting;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\Assessment;
use App\Office\Models\Treasury\PropertyTax\AssessmentDetail;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Financiero\FinancieroApiClient;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Str;
use Money\Money;
use RuntimeException;

/**
 * Pushes an electronic payment's accounting breakdown into Financiero, which
 * remains the system of record for treasury accounting entries. AMS's
 * electronic-payment path creates its own `property_tax_invoices` row with no
 * Financiero write-back, so, unlike `FinancieroForgivenessVoucher`, which
 * references an existing Financiero record, this payload is self-contained:
 * Financiero has nothing to look up by legacy ID for an AMS-originated payment.
 *
 * Failures throw so the caller (`ProcessFinancieroPosting`) can retry and
 * record them; the citizen's payment confirmation never waits on this.
 */
class FinancieroElectronicPaymentVoucher
{
    public static function supports(mixed $payable): bool
    {
        return $payable instanceof Invoice
            || $payable instanceof AuthorizedInvoice
            || $payable instanceof Agreement
            || $payable instanceof IcaPayment;
    }

    /**
     * @param  int  $bookingCycle  how many times this payment was booked and reversed before; Financiero books again only in a later cycle than the reversed one
     * @return array<string, mixed>|null null when the payment settles nothing Financiero books here, Financiero's answer once it accepted it
     *
     * @throws RequestException
     * @throws RuntimeException when Financiero answered without confirming it
     */
    public function post(ElectronicPayment $payment, int $bookingCycle = 0): ?array
    {
        $payable = $payment->settledPayable();

        if ($payable === null && $payment->payable_id !== null) {
            throw new RuntimeException("The document this payment settled [{$payment->payable_type} {$payment->payable_id}] no longer exists, so its voucher cannot be built.");
        }

        if (! self::supports($payable)) {
            return null;
        }

        if ($payable instanceof IcaPayment) {
            $response = self::confirmed(app(FinancieroIcaLiquidation::class)->postVoucher($payment, $payable, $bookingCycle));

            $payable->forceFill(['financiero_receipt_id' => $response['id_recibos'] ?? null])->save();

            return $response;
        }

        return self::confirmed(app(FinancieroApiClient::class)->post('/electronic-payment-voucher', [
            ...$this->buildPayload($payment, $payable),
            ...FinancieroApiClient::mainLineFields(['booking_cycle' => $bookingCycle]),
        ]));
    }

    /**
     * Undoes what `post()` booked in the given cycle, of either kind. Idempotent:
     * a cycle never booked or already reversed answers ok, and a later cycle is
     * never touched. The voucher's accounting period must be open in Financiero:
     * for the user given, or for anyone when AMS reverses it by itself.
     *
     * @param  string|null  $userDocument  the identification number of the staff user who asked for it
     * @return array{ok: true, reversed?: bool, nothing_to_reverse?: bool, already_reversed?: bool}
     *
     * @throws RequestException
     * @throws RuntimeException when Financiero answered without confirming it
     */
    public function reverse(ElectronicPayment $payment, int $bookingCycle, ?string $userDocument = null): array
    {
        $response = self::confirmed(app(FinancieroApiClient::class)->post('/electronic-payment-voucher-reversal', [
            'electronic_payment_id' => $payment->id,
            'booking_cycle' => $bookingCycle,
            ...(filled($userDocument) ? ['user_document' => $userDocument] : []),
        ]), ['reversed', 'nothing_to_reverse', 'already_reversed']);

        $payable = $payment->settledPayable();

        if ($payable instanceof IcaPayment) {
            $payable->forceFill(['financiero_receipt_id' => null])->save();
        }

        return $response;
    }

    /**
     * Any other answer, such as the login page of a Financiero without the
     * endpoint, must not pass for a booking or a reversal.
     *
     * @param  array<string, mixed>  $response
     * @param  list<string>  $outcomes  the outcomes it must report one of; none when `ok` is enough
     * @return array<string, mixed>
     *
     * @throws RuntimeException
     */
    private static function confirmed(array $response, array $outcomes = []): array
    {
        $hasOutcome = $outcomes === [] || array_filter($outcomes, fn (string $outcome): bool => ($response[$outcome] ?? null) === true) !== [];

        if (($response['ok'] ?? null) !== true || ! $hasOutcome) {
            throw new RuntimeException('Financiero did not confirm the operation. It answered: '.($response === [] ? 'nothing AMS can read (is it up to date?)' : Str::limit((string) json_encode($response), 300)));
        }

        return $response;
    }

    /**
     * @param  Invoice|AuthorizedInvoice|Agreement  $payable
     * @return array<string, mixed>
     */
    private function buildPayload(ElectronicPayment $payment, mixed $payable): array
    {
        $property = $payable->property;
        $administrativeCharge = $payable->administrative_charge ?? MoneyFactory::zero();

        return [
            'electronic_payment_id' => $payment->id,
            'payable_type' => match ($payable::class) {
                Invoice::class => 'invoice',
                AuthorizedInvoice::class => 'authorized_invoice',
                Agreement::class => 'agreement',
            },
            'payable_consecutive' => $payable->consecutive,
            'cadastral_code' => $property?->cadastral_code,
            'payer_identification' => $property?->owners()->mainAsOf(max($payable->years))->first()?->identification_number,
            'payment_provider' => $payment->provider,
            'amount' => MoneyFactory::toWholeUnitDecimalString($payment->amount),
            'debit_account' => EntitySetting::current()->bank_account,
            'administrative_charge' => MoneyFactory::toWholeUnitDecimalString($administrativeCharge),
            'assessments' => self::reconcileDetailTotals(
                self::assessmentsPayload($payable->assessments),
                MoneyFactory::ceilToMajorUnit($payment->amount)->subtract(MoneyFactory::ceilToMajorUnit($administrativeCharge)),
            ),
        ];
    }

    /**
     * The per-fiscal-year amounts Financiero's predial accounting works from.
     *
     * @param  iterable<Assessment>  $assessments  with `details` loaded
     * @return list<array<string, mixed>>
     */
    public static function assessmentsPayload(iterable $assessments): array
    {
        return collect($assessments)->map(fn (Assessment $assessment) => [
            'fiscal_year' => $assessment->fiscal_year,
            'details' => $assessment->details->map(fn (AssessmentDetail $detail) => self::balanceDetail([
                'type' => $detail->type,
                'gross_value' => MoneyFactory::toWholeUnitDecimalString($detail->gross_value ?? $detail->net_value ?? MoneyFactory::zero()),
                'net_value' => MoneyFactory::toWholeUnitDecimalString($detail->net_value ?? MoneyFactory::zero()),
                'incentive_discount' => MoneyFactory::toWholeUnitDecimalString($detail->incentive_discount ?? MoneyFactory::zero()),
                'interest' => MoneyFactory::toWholeUnitDecimalString($detail->interest ?? MoneyFactory::zero()),
                'interest_discount' => MoneyFactory::toWholeUnitDecimalString($detail->interest_discount ?? MoneyFactory::zero()),
                'total' => MoneyFactory::toWholeUnitDecimalString($detail->total),
            ]))->all(),
        ])->all();
    }

    /**
     * Makes a detail's whole-peso components add up to its whole-peso total
     * (`net_value + interest - interest_discount`). Ceiling each component on
     * its own can add a peso or two over the ceiled total, and Financiero
     * books the components while checking the total, so the receipt would not
     * match what was paid. Interest absorbs the difference, or the net value
     * when the detail has no interest.
     *
     * @param  array<string, mixed>  $detail  whole-peso strings, as built by `assessmentsPayload()`
     * @return array<string, mixed>
     */
    public static function balanceDetail(array $detail): array
    {
        $total = (int) $detail['total'];
        $net = (int) $detail['net_value'];
        $interest = (int) $detail['interest'];
        $discount = (int) $detail['interest_discount'];

        if ($interest > 0) {
            $netInterest = max(0, $total - $net);
            $net = $total - $netInterest;
            $interest = $netInterest + $discount;
        } else {
            $net = $total - ($interest - $discount);
        }

        return [...$detail, 'net_value' => (string) $net, 'interest' => (string) $interest];
    }

    /**
     * Makes the flattened `details[].total` values sum exactly to `$target`
     * (a whole-unit Money), same as `FinancieroPropertyTaxLiquidation`'s
     * per-year drift correction: ceiling each detail total independently can
     * drift a peso or two from the once-ceiled payment/administrative-charge
     * split, which Financiero rejects as "doesn't add up". The last detail
     * absorbs the difference.
     *
     * @param  list<array<string, mixed>>  $assessments  as returned by `assessmentsPayload()`
     * @return list<array<string, mixed>>
     */
    public static function reconcileDetailTotals(array $assessments, Money $target): array
    {
        $paths = [];

        foreach ($assessments as $assessmentIndex => $assessment) {
            foreach (array_keys($assessment['details']) as $detailIndex) {
                $paths[] = [$assessmentIndex, $detailIndex];
            }
        }

        if ($paths === []) {
            return $assessments;
        }

        $sum = array_sum(array_map(
            fn (array $path) => (int) $assessments[$path[0]]['details'][$path[1]]['total'],
            $paths,
        ));

        $drift = ((int) MoneyFactory::toWholeUnitDecimalString($target)) - $sum;

        [$lastAssessmentIndex, $lastDetailIndex] = $paths[array_key_last($paths)];
        $lastDetail = $assessments[$lastAssessmentIndex]['details'][$lastDetailIndex];
        $lastDetail['total'] = (string) ((int) $lastDetail['total'] + $drift);
        $assessments[$lastAssessmentIndex]['details'][$lastDetailIndex] = self::balanceDetail($lastDetail);

        return $assessments;
    }
}
