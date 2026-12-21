<?php

namespace App\Office\Enums\Treasury\IcaTax;

/**
 * The lines of the national single ICA form (formulario único nacional),
 * numbered as printed. Lines 21 to 24 are worked out by the concepts each
 * entity configures; every other line has a fixed meaning.
 */
enum FormLine: int
{
    case GROSS_INCOME = 8;
    case INCOME_OUTSIDE_MUNICIPALITY = 9;
    case INCOME_IN_MUNICIPALITY = 10;
    case RETURNS_AND_DISCOUNTS = 11;
    case EXPORTS = 12;
    case FIXED_ASSET_SALES = 13;
    case EXCLUDED_INCOME = 14;
    case EXEMPT_INCOME = 15;
    case TAXABLE_INCOME = 16;
    case ACTIVITIES_TAX = 17;
    case INSTALLED_CAPACITY_KW = 18;
    case ENERGY_LAW_56_TAX = 19;
    case ICA_TAX = 20;
    case SIGNS_AND_BILLBOARDS = 21;
    case FINANCIAL_UNITS = 22;
    case FIRE_DEPARTMENT = 23;
    case SECURITY_SURCHARGE = 24;
    case TOTAL_TAX = 25;
    case EXEMPTION = 26;
    case WITHHOLDINGS = 27;
    case SELF_WITHHOLDINGS = 28;
    case PRIOR_ADVANCE = 29;
    case NEXT_ADVANCE = 30;
    case SANCTIONS = 31;
    case PRIOR_FAVOR_BALANCE = 32;
    case BALANCE_DUE = 33;
    case FAVOR_BALANCE = 34;
    case AMOUNT_TO_PAY = 35;
    case DISCOUNT = 36;
    case INTEREST = 37;
    case TOTAL_TO_PAY = 38;
    case VOLUNTARY_PAYMENT = 39;
    case TOTAL_WITH_VOLUNTARY = 40;

    /**
     * Lines the taxpayer or staff type; the engine works out the rest.
     *
     * @return list<self>
     */
    public static function inputs(): array
    {
        return [
            self::GROSS_INCOME, self::INCOME_OUTSIDE_MUNICIPALITY, self::RETURNS_AND_DISCOUNTS, self::EXPORTS,
            self::FIXED_ASSET_SALES, self::EXCLUDED_INCOME, self::EXEMPT_INCOME, self::INSTALLED_CAPACITY_KW,
            self::ENERGY_LAW_56_TAX, self::EXEMPTION, self::WITHHOLDINGS, self::SELF_WITHHOLDINGS,
            self::PRIOR_ADVANCE, self::NEXT_ADVANCE, self::PRIOR_FAVOR_BALANCE, self::VOLUNTARY_PAYMENT,
        ];
    }

    /**
     * Lines a configured concept works out (20 to 24).
     *
     * @return list<self>
     */
    public static function conceptLines(): array
    {
        return [self::ICA_TAX, self::SIGNS_AND_BILLBOARDS, self::FINANCIAL_UNITS, self::FIRE_DEPARTMENT, self::SECURITY_SURCHARGE];
    }

    /**
     * Lines staff may set by hand over the calculated amount, with a reason.
     *
     * @return list<self>
     */
    public static function overridable(): array
    {
        return [...self::conceptLines(), self::SANCTIONS, self::DISCOUNT, self::INTEREST];
    }

    /**
     * Financiero's concept code (`tesoingresos_ica_det.concepto`) for the
     * lines that reduce what is owed or are not a configured concept. Null
     * where Financiero has none: those lines were never posted, and an
     * accountant must name a code before AMS posts them (see the plan,
     * section 4).
     */
    public function defaultFinancieroCode(): ?string
    {
        return match ($this) {
            self::WITHHOLDINGS => 'P11',
            self::NEXT_ADVANCE => 'P12',
            self::PRIOR_ADVANCE => 'P13',
            self::SANCTIONS => '00',
            self::VOLUNTARY_PAYMENT => '04',
            default => null,
        };
    }

    /**
     * Whether the line lowers what is owed (a credit against the tax).
     */
    public function isCredit(): bool
    {
        return in_array($this, [self::EXEMPTION, self::WITHHOLDINGS, self::SELF_WITHHOLDINGS, self::PRIOR_ADVANCE, self::PRIOR_FAVOR_BALANCE], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::GROSS_INCOME => 'Total ingresos ordinarios y extraordinarios del período en todo el país',
            self::INCOME_OUTSIDE_MUNICIPALITY => 'Menos ingresos fuera de este municipio',
            self::INCOME_IN_MUNICIPALITY => 'Total ingresos ordinarios y extraordinarios en este municipio',
            self::RETURNS_AND_DISCOUNTS => 'Menos ingresos por devoluciones, rebajas y descuentos',
            self::EXPORTS => 'Menos ingresos por exportaciones',
            self::FIXED_ASSET_SALES => 'Menos ingresos por venta de activos fijos',
            self::EXCLUDED_INCOME => 'Menos ingresos por actividades excluidas o no sujetas',
            self::EXEMPT_INCOME => 'Menos ingresos por actividades exentas en este municipio',
            self::TAXABLE_INCOME => 'Total ingresos gravables',
            self::ACTIVITIES_TAX => 'Total impuestos de las actividades gravadas',
            self::INSTALLED_CAPACITY_KW => 'Generación de energía: capacidad instalada (kW)',
            self::ENERGY_LAW_56_TAX => 'Impuesto Ley 56 de 1981',
            self::ICA_TAX => 'Total impuesto de industria y comercio',
            self::SIGNS_AND_BILLBOARDS => 'Impuesto de avisos y tableros',
            self::FINANCIAL_UNITS => 'Pago por unidades comerciales adicionales del sector financiero',
            self::FIRE_DEPARTMENT => 'Sobretasa bomberil',
            self::SECURITY_SURCHARGE => 'Sobretasa de seguridad',
            self::TOTAL_TAX => 'Total impuesto a cargo',
            self::EXEMPTION => 'Menos valor de exención o exoneración sobre el impuesto',
            self::WITHHOLDINGS => 'Menos retenciones que le practicaron',
            self::SELF_WITHHOLDINGS => 'Menos autorretenciones',
            self::PRIOR_ADVANCE => 'Menos anticipo liquidado en el año anterior',
            self::NEXT_ADVANCE => 'Anticipo del año siguiente',
            self::SANCTIONS => 'Sanciones',
            self::PRIOR_FAVOR_BALANCE => 'Menos saldo a favor del período anterior sin solicitud de devolución',
            self::BALANCE_DUE => 'Total saldo a cargo',
            self::FAVOR_BALANCE => 'Total saldo a favor',
            self::AMOUNT_TO_PAY => 'Valor a pagar',
            self::DISCOUNT => 'Descuento por pronto pago',
            self::INTEREST => 'Intereses de mora',
            self::TOTAL_TO_PAY => 'Total a pagar',
            self::VOLUNTARY_PAYMENT => 'Pago voluntario',
            self::TOTAL_WITH_VOLUNTARY => 'Total a pagar con pago voluntario',
        };
    }
}
