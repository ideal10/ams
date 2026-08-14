import type { Timestamps } from '@/shared/types/Timestamps';

export type DeclarationTaxableBase = {
    id?: string;
    gross_income: number;
    income_outside_municipality: number;
    income_in_municipality: number;
    returns_rebates_discounts: number;
    export_income: number;
    fixed_asset_sales_income: number;
    excluded_income: number;
    exempt_income: number;
    taxable_base: number;
    installed_capacity_kw: number | null;
    energy_law_56_tax_value: number | null;
    declaration_id?: string;
} & Timestamps;
