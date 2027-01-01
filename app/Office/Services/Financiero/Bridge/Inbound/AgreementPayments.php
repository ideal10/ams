<?php

namespace App\Office\Services\Financiero\Bridge\Inbound;

use App\Office\Enums\Treasury\FinancieroPostingOperation;
use App\Office\Models\Treasury\Financiero\FinancieroPosting;
use App\Office\Models\Treasury\PropertyTax\Agreement;
use App\Office\Models\Treasury\PropertyTax\AgreementInstallment;
use App\Office\Models\Treasury\PropertyTax\AgreementPayment;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * The payments of an AMS agreement that Financiero received and booked, and
 * their reversals. Nothing is sent back: its books already have them.
 */
class AgreementPayments
{
    public function __construct(private InboundMessages $messages) {}

    public function record(Request $request): InboundAnswer
    {
        return $this->messages->handle($request, 'agreement_payment', FinancieroPostingOperation::VOUCHER, 'agreement_consecutive', function (array $body, FinancieroPosting $message): InboundAnswer {
            $collected = Validator::validate($body, [
                'agreement_consecutive' => 'required|integer|min:1',
                'installments' => 'required|array|list|min:1',
                'installments.*.number' => 'required|integer|min:1|distinct',
                'installments.*.amount' => 'required|integer|min:1',
                'collected_on' => 'required|date_format:Y-m-d',
                'receipt_number' => 'required|integer|min:1',
                'ip' => 'nullable|string|max:45',
            ]);

            $payment = $this->pay((int) $collected['agreement_consecutive'], $collected['installments'], $collected['ip'] ?? null, $collected['collected_on'], $message);

            return InboundAnswer::done('recorded', 'Abono registrado.', ['payment_consecutive' => $payment->consecutive], 201);
        });
    }

    public function reverse(Request $request): InboundAnswer
    {
        return $this->messages->handle($request, 'agreement_payment_reversal', FinancieroPostingOperation::VOUCHER_REVERSAL, 'payment_consecutive', function (array $body, FinancieroPosting $message): InboundAnswer {
            $reversal = Validator::validate($body, [
                'payment_key' => 'required|string',
                // Financiero does not know it when the payment's answer was lost.
                'payment_consecutive' => 'present|nullable|integer|min:1',
                'reversed_on' => 'required|date_format:Y-m-d',
            ]);

            $payment = $this->messages->undone($message, $reversal['payment_key'])?->loadPostable()
                ?? AgreementPayment::query()->where('consecutive', $reversal['payment_consecutive'])->first();

            if ($payment === null) {
                return InboundAnswer::nothingToReverse();
            }

            $isReversedNow = $payment->reverse(Carbon::parse($reversal['reversed_on']));
            $message->pointTo($payment);

            return InboundAnswer::reversed($isReversedNow, ['payment_consecutive' => $payment->consecutive]);
        });
    }

    /**
     * A payment from a release before the contract, which has no key and may
     * have cents: each installment is rounded up, as its own voucher does.
     *
     * @param  list<array{number: int, amount: int|float|string}>  $installments
     */
    public function recordFromOldRelease(int $agreementConsecutive, array $installments, ?string $ip): AgreementPayment
    {
        return DB::transaction(fn (): AgreementPayment => $this->pay($agreementConsecutive, $installments, $ip), attempts: 3);
    }

    /**
     * @param  list<array{number: int, amount: int|float|string}>  $installments
     *
     * @throws InboundRefusal
     */
    private function pay(int $agreementConsecutive, array $installments, ?string $ip, ?string $collectedOn = null, ?FinancieroPosting $message = null): AgreementPayment
    {
        // Locked, so that no other payment of it, nor its annulment, comes between these checks and the payment.
        $agreement = Agreement::query()->where('consecutive', $agreementConsecutive)->lockForUpdate()->first()
            ?? throw InboundRefusal::because('data.document_missing', 'El acuerdo no existe en AMS.');

        if ($agreement->annulled_at !== null) {
            throw InboundRefusal::because('data.document_annulled', 'El acuerdo está anulado.');
        }

        $byNumber = $agreement->installments()->whereIn('number', array_column($installments, 'number'))->get()->keyBy('number');
        $amounts = [];

        foreach ($installments as ['number' => $number, 'amount' => $amount]) {
            $installment = $byNumber->get($number) ?? throw InboundRefusal::because('data.payload_invalid', "No existe la cuota Nro. {$number} en el acuerdo.");
            $amounts[$installment->id] = $this->amountOwed($installment, (string) $amount);
        }

        return AgreementPayment::record(
            $agreement,
            $amounts,
            $ip,
            details: ['paid_on' => $collectedOn],
            syncToFinanciero: false,
            message: $message,
        );
    }

    /**
     * What is paid of the installment, in whole pesos.
     *
     * @throws InboundRefusal when that is not owed any more
     */
    private function amountOwed(AgreementInstallment $installment, string $amount): string
    {
        if ($installment->paid_at !== null) {
            throw InboundRefusal::because('data.installment_not_open', "La cuota Nro. {$installment->number} ya está pagada.");
        }

        $paid = MoneyFactory::ceilToMajorUnit(MoneyFactory::fromDecimalString($amount));
        $owed = MoneyFactory::ceilToMajorUnit($installment->amount->subtract($installment->paidAmount()));

        if ($paid->greaterThan($owed)) {
            throw InboundRefusal::because('data.amount_mismatch', "A la cuota Nro. {$installment->number} le faltan \$".MoneyFactory::toWholeUnitDecimalString($owed).', menos de lo que se abona.');
        }

        return MoneyFactory::toDecimalString($paid);
    }
}
