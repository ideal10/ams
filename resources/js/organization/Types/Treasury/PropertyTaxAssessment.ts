import type { SoftDeletes } from "@/shared/Types/SoftDeletes";
import type { Timestamps } from "@/shared/Types/Timestamps";
import type { PropertyRecord } from "./PropertyRecord";

export type PropertyTaxAssessment = {
    id?: number;
    fiscal_year: number;
    state: string;
    late_interest_days: number;
    total_amount: number | null;
    details: Array<any>;
    invoices?: Array<any>;
    statements?: Array<any>;
    property_record?: PropertyRecord;
    rate?: any;
    statute?: any;
    incentive_discount: any;
    interest_discount: any;
    property_record_id?: number;
    property_tax_rate_setting_id?: number;
    property_tax_statute_id?: number;
    property_tax_incentive_discount_id?: number;
    property_tax_interest_discount_id?: number;
} & Timestamps & SoftDeletes;
