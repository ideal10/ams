<?php

namespace App\Office\Enums\Treasury\Ledger;

/**
 * What a ledger line's amount is for. Property tax concepts are named after
 * the assessment detail types (see `YearAmounts::ALLOCATABLE`); interest is
 * kept net of its discount, since that is what is collected. `CREDIT_BALANCE`
 * is money received beyond what was owed (saldo a favor), with no fiscal year.
 */
enum LedgerConcept: string
{
    case ADMINISTRATIVE_CHARGE = 'administrative_charge';
    case PROPERTY = 'property';
    case PROPERTY_INTEREST = 'property_interest';
    case FIRE_DEPARTMENT = 'fire_department';
    case FIRE_DEPARTMENT_INTEREST = 'fire_department_interest';
    case ENVIRONMENTAL = 'environmental';
    case ENVIRONMENTAL_INTEREST = 'environmental_interest';
    case STREET_LIGHTING = 'street_lighting';
    case ICA = 'ica';
    case ICA_INTEREST = 'ica_interest';
    case CREDIT_BALANCE = 'credit_balance';

    /**
     * The capital concept of an assessment detail type.
     */
    public static function forDetailType(string $type): self
    {
        return self::from($type);
    }

    /**
     * The interest concept of an assessment detail type, or null when the
     * type accrues no interest.
     */
    public static function interestForDetailType(string $type): ?self
    {
        return self::tryFrom($type.'_interest');
    }

    public function isInterest(): bool
    {
        return str_ends_with($this->value, '_interest');
    }

    /**
     * Where a payment goes first within one fiscal year, following Estatuto
     * Tributario art. 804: charges and sanctions, then interest, then the tax
     * itself. Lower goes first; concepts of the same group keep this order.
     */
    public function imputationOrder(): int
    {
        return match ($this) {
            self::ADMINISTRATIVE_CHARGE => 0,
            self::PROPERTY_INTEREST => 10,
            self::FIRE_DEPARTMENT_INTEREST => 11,
            self::ENVIRONMENTAL_INTEREST => 12,
            self::ICA_INTEREST => 13,
            self::PROPERTY => 20,
            self::FIRE_DEPARTMENT => 21,
            self::ENVIRONMENTAL => 22,
            self::STREET_LIGHTING => 23,
            self::ICA => 24,
            self::CREDIT_BALANCE => 99,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::ADMINISTRATIVE_CHARGE => 'Cargo administrativo',
            self::PROPERTY => 'Predial',
            self::PROPERTY_INTEREST => 'Intereses predial',
            self::FIRE_DEPARTMENT => 'Sobretasa bomberil',
            self::FIRE_DEPARTMENT_INTEREST => 'Intereses sobretasa bomberil',
            self::ENVIRONMENTAL => 'Sobretasa ambiental',
            self::ENVIRONMENTAL_INTEREST => 'Intereses sobretasa ambiental',
            self::STREET_LIGHTING => 'Alumbrado público',
            self::ICA => 'Industria y comercio',
            self::ICA_INTEREST => 'Intereses industria y comercio',
            self::CREDIT_BALANCE => 'Saldo a favor',
        };
    }
}
