<?php

namespace App\Office\Http\Controllers\Api\Ecollect;

use App\Http\Controllers\Controller;
use App\Models\ElectronicPaymentSetting;
use App\Office\Enums\Treasury\TransactionStatus;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Services\Treasury\EcollectAgentAgreementInstallmentLookupService;
use App\Office\Services\Treasury\EcollectAgentIcaLookupService;
use App\Office\Services\Treasury\EcollectAgentInvoiceLookupService;
use App\Office\Services\Treasury\EcollectAgentOtherCollectionLookupService;
use App\Office\Services\Treasury\EcollectAgentReference;
use App\Office\Services\Treasury\ElectronicPaymentService;
use App\Office\Services\Treasury\Financiero\FinancieroPostingRecorder;
use App\Office\Services\Treasury\IcaTax\EcollectIcaSlipLookup;
use App\Office\Services\Treasury\IcaTax\PaymentSlipService;
use App\Office\Support\LocalDate;
use App\Office\Support\Money\MoneyFactory;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Money\Money;
use RuntimeException;
use Throwable;

/**
 * "Pago de Factura" — eCollect ERP Agent's NotifyPayments.
 *
 * The endpoint is unauthenticated (eCollect does not sign these calls).
 * eCollect retries this call on any non-SUCCESS response, so a ticket
 * already recorded short-circuits rather than reprocessing the payment.
 *
 * Every notification is kept as an `ElectronicPayment` for audit, rejected
 * ones included (status `error`, or `declined` for a non-OK `TranState`, with
 * the reason in its service data). A rejected one has no payable; when the
 * notification is accepted, that row becomes the first document's payment.
 *
 * A document whose `ServiceCode` is the tenant's ICA service code settles
 * an installment of a Financiero ICA liquidation; anything else is a
 * property tax invoice.
 *
 * A document with the agreement installment service code is a Financiero
 * property tax agreement installment, which AMS does not model: the payment
 * is only recorded, as the attempt's electronic payment with no payable and
 * the installment named in `external_reference`, for staff to book as an
 * abono in Financiero. Such a document must be the only one of its ticket.
 *
 * A document with the other collections service code is a Financiero other
 * collection (`otros recaudos`), recorded the same way for staff to book as a
 * cash receipt in Financiero. It must also be the only one of its ticket.
 */
class PaymentNotificationController extends Controller
{
    public function __construct(
        protected EcollectAgentInvoiceLookupService $invoices,
        protected EcollectAgentIcaLookupService $icaPayments,
        protected EcollectAgentAgreementInstallmentLookupService $agreementInstallments,
        protected EcollectAgentOtherCollectionLookupService $otherCollections,
        protected EcollectAgentReference $references,
    ) {}

    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'TicketId' => 'required|string',
            'TrazabilityCode' => 'nullable|string',
            'TransValue' => 'required|numeric',
            'TranState' => 'nullable|string',
            'BankProcessDate' => 'nullable|string',
            'SessionToken' => 'nullable|string',
            'DocumentsArray' => 'required|array|min:1',
            'DocumentsArray.*.ServiceCode' => 'nullable|string',
            'DocumentsArray.*.ReferenceArray' => 'required|array|min:2',
        ]);

        if ($this->isRecorded($validated['TicketId'])) {
            return $this->respond('SUCCESS');
        }

        $attempt = $this->recordAttempt($validated);

        try {
            // Optional: without a setting the default service codes apply.
            $setting = app(ElectronicPaymentService::class)->latestSettingForType('ecollect');

            if (($validated['TranState'] ?? 'OK') !== 'OK') {
                throw new \DomainException("Notification TranState is {$validated['TranState']}, not OK.");
            }

            $returnCode = DB::transaction(function () use ($validated, $setting, $attempt) {
                if ($this->isRecorded($validated['TicketId'])) {
                    return 'SUCCESS';
                }

                $payables = collect($validated['DocumentsArray'])
                    ->map(fn (array $document) => $this->resolveDocument($document, $setting));

                if ($payables->contains(fn (Model|array $payable) => is_array($payable) && array_key_exists('id_recaudo', $payable))) {
                    return $this->recordOtherCollection($payables, $attempt, (string) $validated['TransValue']);
                }

                if ($payables->contains(fn (Model|array $payable) => is_array($payable))) {
                    return $this->recordAgreementInstallment($payables, $attempt, (string) $validated['TransValue']);
                }

                if ($payables->contains(fn (Model|array $payable) => $payable instanceof PaymentSlip)) {
                    return $this->recordIcaSlip($payables, $attempt, $validated);
                }

                // Each invoice was quoted in whole pesos, so the ticket is the sum of those.
                $this->assertPaidAmountMatches(
                    $payables->reduce(fn (Money $total, Model $payable) => $total->add(MoneyFactory::ceilToMajorUnit($payable->amount)), MoneyFactory::zero()),
                    (string) $validated['TransValue'],
                );

                $payment = ElectronicPayment::findOrFail($attempt->id);

                foreach ($payables as $payable) {
                    if (! $payable->exists) {
                        $payable->save();
                    }

                    if ($payment === null) {
                        $payment = ElectronicPayment::fromPayable($payable, ['currency' => 'COP', 'provider' => 'ecollect']);
                        $payment->save();
                        $payment->setServiceTransactionId($validated['TicketId']);
                        $payment->insertServiceData('ecollect_agent_notification', Arr::except($validated, ['SessionToken']));
                    } else {
                        $payment->amount = $payable->amount;
                        $payment->payable()->associate($payable);
                    }

                    $payment->updateStatus(TransactionStatus::SUCCEEDED);
                    $payment = null;
                }

                return 'SUCCESS';
            });

            return $this->respond($returnCode);
        } catch (UniqueConstraintViolationException $e) {
            // A concurrent retry of the same ticket won the race; anything else is a different payment colliding.
            if ($this->isRecorded($validated['TicketId'])) {
                return $this->respond('SUCCESS');
            }

            return $this->reject($validated, $attempt, $e);
        } catch (Throwable $e) {
            return $this->reject($validated, $attempt, $e);
        }
    }

    /**
     * Only an accepted ticket counts: a rejected attempt on file must not
     * make eCollect's retry look like a payment already settled.
     */
    private function isRecorded(string $ticketId): bool
    {
        return ElectronicPayment::where('service_transaction_id', $ticketId)
            ->where('status', TransactionStatus::SUCCEEDED)
            ->exists();
    }

    /**
     * The audit row for this ticket, created when the call first arrives and
     * reused by eCollect's retries so a flood of retries is one row.
     *
     * @param  array<string, mixed>  $validated
     */
    private function recordAttempt(array $validated): ElectronicPayment
    {
        $attempt = ElectronicPayment::where('service_transaction_id', $validated['TicketId'])
            ->whereNull('payable_id')
            ->first();

        if ($attempt === null) {
            $attempt = new ElectronicPayment([
                'status' => TransactionStatus::PROCESSING,
                'provider' => 'ecollect',
                'amount' => $validated['TransValue'],
                'currency' => 'COP',
            ]);
            $attempt->save();
            $attempt->setServiceTransactionId($validated['TicketId']);
        }

        $attempt->status = TransactionStatus::PROCESSING;
        $attempt->insertServiceData('ecollect_agent_notification', Arr::except($validated, ['SessionToken']));
        $attempt->save();

        return $attempt;
    }

    /**
     * Records an accepted agreement installment payment on the attempt's row.
     * It does not go through `updateStatus()`: there is no payable to mark
     * paid and no Financiero voucher to post. The settled check is repeated
     * under a lock so two tickets cannot both take the same installment.
     *
     * @param  Collection<int, Model|array<string, mixed>>  $documents
     */
    private function recordAgreementInstallment(Collection $documents, ElectronicPayment $attempt, string $reportedAmount): string
    {
        if ($documents->count() !== 1) {
            throw new RuntimeException('An agreement installment must be the only document of its ticket.');
        }

        $installment = $documents->first();
        $externalReference = EcollectAgentAgreementInstallmentLookupService::externalReference($installment);
        $amount = EcollectAgentAgreementInstallmentLookupService::amount($installment);

        $this->assertPaidAmountMatches($amount, $reportedAmount);

        $alreadySettled = ElectronicPayment::where('external_reference', $externalReference)
            ->where('status', TransactionStatus::SUCCEEDED)
            ->lockForUpdate()
            ->exists();

        if ($alreadySettled) {
            throw new RuntimeException("Agreement installment [{$externalReference}] was already paid electronically.");
        }

        $payment = ElectronicPayment::findOrFail($attempt->id);
        $payment->amount = $amount;
        $payment->external_reference = $externalReference;
        $payment->status = TransactionStatus::SUCCEEDED;
        $payment->processed_at = now();
        $payment->insertServiceData('financiero_agreement_installment', Arr::only($installment, [
            'idacuerdo', 'tercero', 'codcatastral', 'installment', 'installments', 'amount', 'due_date',
        ]));
        $payment->save();

        // Financiero has no endpoint to book it: staff do, from the postings screen's list.
        app(FinancieroPostingRecorder::class)->manual($payment, 'booking', ['external_reference' => $externalReference]);

        return 'SUCCESS';
    }

    /**
     * Records an accepted ICA slip payment: the slip is paid through
     * `PaymentSlipService` (ledger payment, Financiero receipt queued), and
     * the attempt's row is marked succeeded with no payable, like an
     * agreement installment. A slip already paid by another ticket, expired
     * or for another amount is refused and the ticket rejected.
     *
     * @param  Collection<int, Model|array<string, mixed>>  $documents
     * @param  array<string, mixed>  $validated
     */
    private function recordIcaSlip(Collection $documents, ElectronicPayment $attempt, array $validated): string
    {
        if ($documents->count() !== 1) {
            throw new RuntimeException('An ICA payment slip must be the only document of its ticket.');
        }

        /** @var PaymentSlip $slip */
        $slip = $documents->first();
        $amount = MoneyFactory::fromDecimalString(number_format((float) $validated['TransValue'], 2, '.', ''));
        $this->assertPaidAmountMatches($slip->total, (string) $validated['TransValue']);

        app(PaymentSlipService::class)->recordPayment($slip, $amount, CarbonImmutable::parse(LocalDate::today()), 'eCollect '.$validated['TicketId']);

        $payment = ElectronicPayment::findOrFail($attempt->id);
        $payment->amount = $slip->total;
        $payment->external_reference = EcollectIcaSlipLookup::externalReference($slip);
        $payment->status = TransactionStatus::SUCCEEDED;
        $payment->processed_at = now();
        $payment->insertServiceData('ica_payment_slip', [
            'slip_id' => $slip->id,
            'number' => $slip->number,
            'declaration_id' => $slip->declaration_id,
            'tercero' => $slip->declaration->taxpayer_identification,
        ]);
        $payment->save();

        return 'SUCCESS';
    }

    /**
     * Records an accepted other collection payment on the attempt's row, the
     * way `recordAgreementInstallment()` does: no payable to mark paid and no
     * Financiero voucher to post, since Financiero stays the source of truth
     * and staff book the cash receipt there. The settled check is repeated
     * under a lock so two tickets cannot both take the same collection.
     *
     * @param  Collection<int, Model|array<string, mixed>>  $documents
     */
    private function recordOtherCollection(Collection $documents, ElectronicPayment $attempt, string $reportedAmount): string
    {
        if ($documents->count() !== 1) {
            throw new RuntimeException('An other collection must be the only document of its ticket.');
        }

        $collection = $documents->first();
        $externalReference = EcollectAgentOtherCollectionLookupService::externalReference($collection);
        $amount = EcollectAgentOtherCollectionLookupService::amount($collection);

        $this->assertPaidAmountMatches($amount, $reportedAmount);

        $alreadySettled = ElectronicPayment::where('external_reference', $externalReference)
            ->where('status', TransactionStatus::SUCCEEDED)
            ->lockForUpdate()
            ->exists();

        if ($alreadySettled) {
            throw new RuntimeException("Other collection [{$externalReference}] was already paid electronically.");
        }

        $payment = ElectronicPayment::findOrFail($attempt->id);
        $payment->amount = $amount;
        $payment->external_reference = $externalReference;
        $payment->status = TransactionStatus::SUCCEEDED;
        $payment->processed_at = now();
        $payment->insertServiceData('financiero_other_collection', Arr::only($collection, [
            'id_recaudo', 'tercero', 'date', 'year', 'concept', 'total',
        ]));
        $payment->save();

        // Financiero has no endpoint to book it: staff do, from the postings screen's list.
        app(FinancieroPostingRecorder::class)->manual($payment, 'booking', ['external_reference' => $externalReference]);

        return 'SUCCESS';
    }

    /**
     * @param  array<string, mixed>  $document
     * @return Model|array<string, mixed> The payable, or the Financiero agreement installment or other collection
     */
    private function resolveDocument(array $document, ?ElectronicPaymentSetting $setting): Model|array
    {
        [$reference1, $rawReference2] = $document['ReferenceArray'];
        $reference3 = $document['ReferenceArray'][2] ?? null;

        ['kind' => $kind, 'reference2' => $reference2] = $this->references->interpret($document['ServiceCode'] ?? null, $rawReference2, $setting);

        if ($kind === 'missing_service_code') {
            throw new RuntimeException("ServiceCode is required when Reference2 [{$rawReference2}] is not a barcode field.");
        }

        if ($kind === 'unknown') {
            throw new RuntimeException("Reference [{$rawReference2}] is for a service this entity does not collect.");
        }

        if ($kind === 'other_collection') {
            return $this->otherCollections->resolve($reference1, $reference2)->first()
                ?? throw new RuntimeException("No other collection pending for reference [{$reference1}, {$rawReference2}].");
        }

        if ($kind === 'agreement_installment') {
            return $this->agreementInstallments->resolve($reference1, $reference2, $reference3)->first()
                ?? throw new RuntimeException("No agreement installment due for reference [{$reference1}, {$reference2}, {$reference3}].");
        }

        if ($kind === 'ica' && EcollectIcaSlipLookup::applies()) {
            return app(EcollectIcaSlipLookup::class)->resolve($reference1, $reference2)->first()
                ?? throw new RuntimeException("No open ICA payment slip for reference [{$reference1}, {$rawReference2}].");
        }

        if ($kind === 'ica') {
            return $this->icaPayments->resolve($reference1, $reference2, $reference3)->first()
                ?? throw new RuntimeException("No matching ICA installment for reference [{$reference1}, {$reference2}, {$reference3}].");
        }

        return $this->invoices->resolve($reference1, $reference2)->first()
            ?? throw new RuntimeException("No matching invoice for reference [{$reference1}, {$reference2}].");
    }

    private function assertPaidAmountMatches(Money $expected, string $reportedAmount): void
    {
        if (! MoneyFactory::equalsWholeUnits($expected, $reportedAmount)) {
            throw new RuntimeException(sprintf(
                'Reported amount %s does not match the documents total %s.',
                $reportedAmount,
                MoneyFactory::toWholeUnitDecimalString($expected),
            ));
        }
    }

    private function respond(string $returnCode): JsonResponse
    {
        return response()->json(['ReturnCode' => $returnCode]);
    }

    /**
     * Fails closed: eCollect keeps retrying a non-SUCCESS answer. The reason
     * is kept on the attempt's electronic payment, which is how a rejected
     * notification stays auditable.
     *
     * @param  array<string, mixed>  $validated
     */
    private function reject(array $validated, ElectronicPayment $attempt, Throwable $e): JsonResponse
    {
        $rejected = ElectronicPayment::find($attempt->id);

        if ($rejected !== null && $rejected->status !== TransactionStatus::SUCCEEDED) {
            $rejected->status = $e instanceof \DomainException ? TransactionStatus::DECLINED : TransactionStatus::ERROR;
            $rejected->processed_at = now();
            $rejected->insertServiceData('ecollect_agent_rejection', ['reason' => $e->getMessage(), 'exception' => $e::class]);
            $rejected->save();
        }

        Log::error('eCollect payment notification rejected: '.$e->getMessage(), [
            'ticket_id' => $validated['TicketId'],
            'electronic_payment_id' => $attempt->id,
            'exception' => $e,
        ]);

        return response()->json(['ReturnCode' => 'FAIL_SYSTEM', 'ReturnDesc' => 'Payment notification rejected.'], 422);
    }
}
