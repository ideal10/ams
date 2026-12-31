<?php

namespace App\Office\Support\Treasury;

use App\Office\Enums\Treasury\ElectronicPaymentKind;
use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Support\Money\MoneyFactory;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Str;

/**
 * What staff see of an electronic payment. The gateways' raw messages stay
 * out: they carry personal data and, in errors, stack traces.
 */
class ElectronicPaymentPresenter
{
    /**
     * @return array<string, mixed>
     */
    public function row(ElectronicPayment $payment): array
    {
        $kind = ElectronicPaymentKind::of($payment);

        return [
            'id' => $payment->id,
            'created_at' => $payment->created_at?->toIso8601String(),
            'processed_at' => $payment->processed_at?->toIso8601String(),
            'status' => $payment->status->value,
            'status_label' => $payment->status->label(),
            'kind' => $kind->value,
            'kind_label' => $kind->label(),
            'provider' => $payment->provider,
            'ticket' => $payment->service_transaction_id,
            'cus' => $payment->cus,
            'amount' => MoneyFactory::toDecimalString($payment->amount),
            ...$this->concept($payment, $kind),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    public function detail(ElectronicPayment $payment): array
    {
        return [
            ...$this->row($payment),
            'currency' => $payment->currency,
            'external_reference' => $payment->external_reference,
            'document' => $this->document($payment),
            'ica_declaration_id' => $payment->serviceDataFor('ica_payment_slip')['declaration_id'] ?? null,
            'history' => $this->history($payment),
        ];
    }

    /**
     * What was paid, who for and on which property.
     *
     * @return array{concept: ?string, taxpayer: ?string, cadastral_code: ?string}
     */
    private function concept(ElectronicPayment $payment, ElectronicPaymentKind $kind): array
    {
        $payable = $payment->payable;

        if ($payable instanceof Invoice || $payable instanceof AuthorizedInvoice) {
            return [
                'concept' => __('office.treasury.electronic_payment_concept.'.$payable->getMorphClass(), ['number' => $payable->consecutive]),
                'taxpayer' => null,
                'cadastral_code' => $payable->property?->cadastral_code,
            ];
        }

        if ($payable instanceof IcaPayment) {
            return [
                'concept' => __('office.treasury.electronic_payment_concept.ica_payment', [
                    'number' => $payable->financiero_liquidation_id,
                    'installment' => $payable->installment,
                    'installments' => $payable->installments,
                ]),
                'taxpayer' => $payable->taxpayer_identification,
                'cadastral_code' => null,
            ];
        }

        $data = match ($kind) {
            ElectronicPaymentKind::IcaTax => $payment->serviceDataFor('ica_payment_slip'),
            ElectronicPaymentKind::AgreementInstallment => $payment->serviceDataFor('financiero_agreement_installment'),
            ElectronicPaymentKind::OtherCollection => $payment->serviceDataFor('financiero_other_collection'),
            default => [],
        };

        return [
            'concept' => match ($kind) {
                ElectronicPaymentKind::IcaTax => __('office.treasury.electronic_payment_concept.ica_payment_slip', ['number' => $data['number'] ?? '—']),
                ElectronicPaymentKind::AgreementInstallment => __('office.treasury.electronic_payment_concept.agreement_installment', [
                    'number' => $data['idacuerdo'] ?? '—',
                    'installment' => $data['installment'] ?? '—',
                    'installments' => $data['installments'] ?? '—',
                ]),
                ElectronicPaymentKind::OtherCollection => __('office.treasury.electronic_payment_concept.other_collection', ['number' => $data['id_recaudo'] ?? '—']),
                default => null,
            },
            'taxpayer' => isset($data['tercero']) ? (string) $data['tercero'] : null,
            'cadastral_code' => $data['codcatastral'] ?? null,
        ];
    }

    /**
     * The AMS document it pays, when it has a page of its own.
     *
     * @return array{type: string, id: string, property_id: ?string, consecutive: int, years: list<int>, due_date: ?string, paid_at: ?string, annulled_at: ?string}|null
     */
    private function document(ElectronicPayment $payment): ?array
    {
        $payable = $payment->payable;

        if (! $payable instanceof Invoice && ! $payable instanceof AuthorizedInvoice) {
            return null;
        }

        return [
            'type' => $payable->getMorphClass(),
            'id' => $payable->id,
            'property_id' => $payable->property_id,
            'consecutive' => $payable->consecutive,
            'years' => $payable->years ?? [],
            'due_date' => $payable->due_date?->toIso8601String(),
            'paid_at' => $payable->paid_at?->toIso8601String(),
            'annulled_at' => $payable->annulled_at?->toIso8601String(),
        ];
    }

    /**
     * @return list<array{id: int, at: ?string, label: string, failed: bool, detail: ?string}>
     */
    private function history(ElectronicPayment $payment): array
    {
        return collect($payment->service_data)
            // Rows imported from v0.1 keep another shape.
            ->filter(fn (mixed $entry): bool => is_array($entry) && isset($entry['action']))
            ->values()
            ->map(function (array $entry, int $index): array {
                $data = is_array($entry['data'] ?? null) ? $entry['data'] : [];
                $error = $data['reason'] ?? $data['error'] ?? $data['exception'] ?? null;
                $key = 'office.treasury.electronic_payment_action.'.$entry['action'];

                return [
                    'id' => $index,
                    'at' => $entry['timestamp'] ?? null,
                    'label' => Lang::has($key) ? __($key) : $entry['action'],
                    'failed' => $error !== null,
                    'detail' => $error === null ? null : $this->firstLine((string) $error),
                ];
            })
            ->all();
    }

    /**
     * An exception saved as text, without its file, line and trace.
     */
    private function firstLine(string $error): string
    {
        $line = Str::before($error, "\n");

        return Str::limit((string) preg_replace(['/ in \/\S+:\d+$/', '/^[\w\\\\]+(?:Exception|Error): /'], '', $line), 300);
    }
}
