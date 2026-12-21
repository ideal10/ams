<?php

namespace App\Office\Enums\Treasury\Ledger;

/**
 * What a ledger line's amount is for. Property tax concepts are named after
 * the assessment detail types (see `YearAmounts::ALLOCATABLE`); interest is
 * kept net of its discount, since that is what is collected. `CREDIT_BALANCE`
 * is money received beyond what was owed (saldo a favor), with no fiscal year.
 * ICA lines also carry Financiero's concept code (`TransactionLine::concept_code`),
 * since each entity configures its own ICA concepts.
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
    case ICA_SANCTION = 'ica_sanction';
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
     * The group the concept is imputed with. The administrative charge counts
     * as a sanction, as art. 804 pays it before interest and the tax.
     */
    public function category(): LedgerCategory
    {
        return match ($this) {
            self::ADMINISTRATIVE_CHARGE,
            self::ICA_SANCTION => LedgerCategory::SANCTION,
            self::PROPERTY_INTEREST,
            self::FIRE_DEPARTMENT_INTEREST,
            self::ENVIRONMENTAL_INTEREST,
            self::ICA_INTEREST => LedgerCategory::INTEREST,
            self::PROPERTY,
            self::FIRE_DEPARTMENT,
            self::ENVIRONMENTAL,
            self::STREET_LIGHTING,
            self::ICA => LedgerCategory::TAX,
            self::CREDIT_BALANCE => LedgerCategory::CREDIT,
        };
    }

    /**
     * The concept's place among those of its category, lower first. The
     * category decides first (`LedgerCategory::imputationOrder()`).
     */
    public function imputationOrder(): int
    {
        return match ($this) {
            self::ADMINISTRATIVE_CHARGE => 0,
            self::ICA_SANCTION => 1,
            self::PROPERTY_INTEREST => 0,
            self::FIRE_DEPARTMENT_INTEREST => 1,
            self::ENVIRONMENTAL_INTEREST => 2,
            self::ICA_INTEREST => 3,
            self::PROPERTY => 0,
            self::FIRE_DEPARTMENT => 1,
            self::ENVIRONMENTAL => 2,
            self::STREET_LIGHTING => 3,
            self::ICA => 4,
            self::CREDIT_BALANCE => 0,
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
            self::ICA_SANCTION => 'Sanciones industria y comercio',
            self::CREDIT_BALANCE => 'Saldo a favor',
        };
    }
}
