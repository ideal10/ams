import type { Timestamps } from '@/shared/types/Timestamps';
import type { PropertyTaxAgreementInstallment } from '@/private/types/treasury/PropertyTaxAgreementInstallment';

export type PropertyTaxAgreementPayment = {
    id?: string;
    agreement_id?: string;
    consecutive?: number;
    amount: number;
    ip?: string | null;
    reversed_at?: string | null;
    installments?: Array<PropertyTaxAgreementInstallment>;
} & Timestamps;
