<?php

namespace App\Office\Services\Treasury\IcaTax;

use App\Enums\TenantFeature;
use App\Office\Enums\Treasury\IcaTax\PaymentSlipStatus;
use App\Office\Models\Treasury\IcaTax\PaymentSlip;
use App\Office\Services\Parties\IdentificationNumber;
use App\Office\Support\LocalDate;
use Illuminate\Support\Collection;

/**
 * With `ica-tax` on, eCollect's ICA service code names AMS payment slips:
 * Reference1 is the taxpayer's identification, Reference2 the slip number
 * (or the barcode field that decodes to it). Only open slips that have not
 * expired are payable, for exactly their total. Old Financiero liquidation
 * numbers are below every slip number and resolve to nothing: the taxpayer
 * asks for an AMS slip instead.
 */
class EcollectIcaSlipLookup
{
    public const string EXTERNAL_REFERENCE_PREFIX = 'ica-slip:';

    public static function applies(): bool
    {
        return TenantFeature::IcaTax->active();
    }

    /**
     * @return Collection<int, PaymentSlip>
     */
    public function resolve(?string $reference1, ?string $reference2): Collection
    {
        if (blank($reference2) || ! ctype_digit($reference2)) {
            return new Collection;
        }

        $identification = IdentificationNumber::normalize((string) $reference1);

        return PaymentSlip::query()
            ->with('declaration')
            ->where('number', (int) $reference2)
            ->where('status', PaymentSlipStatus::OPEN)
            ->whereDate('expires_on', '>=', LocalDate::today())
            ->when($identification !== '', fn ($query) => $query->whereHas('declaration', fn ($declaration) => $declaration->where('taxpayer_identification', $identification)))
            ->get();
    }

    public static function externalReference(PaymentSlip $slip): string
    {
        return self::EXTERNAL_REFERENCE_PREFIX.$slip->number;
    }
}
