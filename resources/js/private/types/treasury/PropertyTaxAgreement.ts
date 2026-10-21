import type { Timestamps } from '@/shared/types/Timestamps';
import type { SoftDeletes } from '@/shared/types/SoftDeletes';
import type { PropertyTaxAgreementInstallment } from '@/private/types/treasury/PropertyTaxAgreementInstallment';
import type { PropertyTaxAgreementPayment } from '@/private/types/treasury/PropertyTaxAgreementPayment';
import type { PropertyTaxAssessment } from '@/private/types/treasury/PropertyTaxAssessment';
import type { Property } from '@/private/types/treasury/Property';

export type PropertyTaxAgreement = {
    id?: string;
    property_id?: string | null;
    account_statement_id?: string | null;
    consecutive?: number;
    total_amount: number;
    years: Array<number>;
    agreed_at?: string;
    annulled_at?: string | null;
    paid_at?: string | null;
    ip?: string | null;
    installments_count?: number;
    paid_installments_count?: number;
    paid_amount?: string | number | null;
    installments?: Array<PropertyTaxAgreementInstallment>;
    assessments?: Array<PropertyTaxAssessment>;
    payments?: Array<PropertyTaxAgreementPayment>;
    property?: Property;
} & Timestamps & SoftDeletes;
