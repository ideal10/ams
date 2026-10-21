import type { Timestamps } from '@/shared/types/Timestamps';
import type { PropertyTaxAgreementInstallment } from '@/private/types/treasury/PropertyTaxAgreementInstallment';

export type PropertyTaxAgreementPayment = {
    id?: string;
    agreement_id?: string;
    consecutive?: number;
    amount: number;
    ip?: string | null;
    reversed_at?: string | null;
    payment_method?: 'bank' | 'cash' | null;
    paid_on?: string | null;
    concept?: string | null;
    settled_years?: Array<number> | null;
    financiero_synced_at?: string | null;
    financiero_sync_error?: string | null;
    installments?: Array<PropertyTaxAgreementInstallment>;
} & Timestamps;
