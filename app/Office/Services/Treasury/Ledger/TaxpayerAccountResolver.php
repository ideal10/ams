<?php

namespace App\Office\Services\Treasury\Ledger;

use App\Office\Enums\Treasury\Ledger\TaxType;
use App\Office\Models\Treasury\Ledger\TaxpayerAccount;
use App\Office\Models\Treasury\Property;

/**
 * Finds or opens the account a taxpayer's movements go to: one per
 * identification number and tax.
 */
class TaxpayerAccountResolver
{
    /** Prefix of the identification of a property whose owner is unknown. */
    public const UNKNOWN_OWNER_PREFIX = 'predio:';

    public function forIdentification(string $identification, TaxType $taxType, ?string $name = null): TaxpayerAccount
    {
        $account = TaxpayerAccount::query()->createOrFirst(
            ['taxpayer_identification' => trim($identification), 'tax_type' => $taxType],
            ['taxpayer_name' => $name],
        );

        if ($name !== null && $account->taxpayer_name === null) {
            $account->forceFill(['taxpayer_name' => $name])->save();
        }

        return $account;
    }

    /**
     * The property tax account of the property's main owner as of the fiscal
     * year, the same payer Financiero's vouchers name. A property with no
     * owner on record gets an account of its own, keyed by its cadastral code.
     */
    public function forProperty(Property $property, int $fiscalYear): TaxpayerAccount
    {
        $owner = $property->owners()->mainAsOf($fiscalYear)->first();

        if ($owner === null || blank($owner->identification_number)) {
            return $this->forIdentification(
                self::UNKNOWN_OWNER_PREFIX.($property->cadastral_code ?? $property->id),
                TaxType::PROPERTY_TAX,
            );
        }

        return $this->forIdentification((string) $owner->identification_number, TaxType::PROPERTY_TAX, $owner->name);
    }
}
