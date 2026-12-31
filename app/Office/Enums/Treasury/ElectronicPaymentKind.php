<?php

namespace App\Office\Enums\Treasury;

use App\Office\Models\Treasury\ElectronicPayment;
use App\Office\Models\Treasury\IcaPayment;
use App\Office\Models\Treasury\PropertyTax\AuthorizedInvoice;
use App\Office\Models\Treasury\PropertyTax\Invoice;
use App\Office\Services\Treasury\EcollectAgentAgreementInstallmentLookupService;
use App\Office\Services\Treasury\EcollectAgentOtherCollectionLookupService;
use App\Office\Services\Treasury\IcaTax\EcollectIcaSlipLookup;
use Illuminate\Database\Eloquent\Builder;

/**
 * What an electronic payment pays for: a document of AMS it settles, or one
 * named in `external_reference` (an ICA payment slip, or a document of
 * Financiero).
 */
enum ElectronicPaymentKind: string
{
    case PropertyTax = 'property_tax';
    case IcaTax = 'ica_tax';
    case AgreementInstallment = 'agreement_installment';
    case OtherCollection = 'other_collection';
    /** A notification that matched no document. */
    case Unidentified = 'unidentified';

    public static function of(ElectronicPayment $payment): self
    {
        foreach (self::cases() as $kind) {
            if (in_array($payment->payable_type, $kind->payableTypes(), true)) {
                return $kind;
            }

            $prefix = $kind->referencePrefix();

            if ($prefix !== null && str_starts_with((string) $payment->external_reference, $prefix)) {
                return $kind;
            }
        }

        return self::Unidentified;
    }

    public function label(): string
    {
        return __('office.treasury.electronic_payment_kind.'.$this->value);
    }

    /**
     * @param  Builder<ElectronicPayment>  $query
     */
    public function constrain(Builder $query): void
    {
        if ($this === self::Unidentified) {
            $query->whereNull('payable_type')->where(function (Builder $query): void {
                $query->whereNull('external_reference')->orWhere(function (Builder $query): void {
                    foreach (self::cases() as $kind) {
                        if ($kind->referencePrefix() !== null) {
                            $query->where('external_reference', 'not like', $kind->referencePrefix().'%');
                        }
                    }
                });
            });

            return;
        }

        $prefix = $this->referencePrefix();

        $query->where(fn (Builder $query) => $query
            ->whereIn('payable_type', $this->payableTypes())
            ->when($prefix !== null, fn (Builder $query) => $query->orWhere('external_reference', 'like', $prefix.'%')));
    }

    /**
     * @return list<string>
     */
    private function payableTypes(): array
    {
        $classes = match ($this) {
            self::PropertyTax => [Invoice::class, AuthorizedInvoice::class],
            self::IcaTax => [IcaPayment::class],
            default => [],
        };

        return array_map(fn (string $class): string => (new $class)->getMorphClass(), $classes);
    }

    private function referencePrefix(): ?string
    {
        return match ($this) {
            self::IcaTax => EcollectIcaSlipLookup::EXTERNAL_REFERENCE_PREFIX,
            self::AgreementInstallment => EcollectAgentAgreementInstallmentLookupService::EXTERNAL_REFERENCE_PREFIX,
            self::OtherCollection => EcollectAgentOtherCollectionLookupService::EXTERNAL_REFERENCE_PREFIX,
            default => null,
        };
    }
}
