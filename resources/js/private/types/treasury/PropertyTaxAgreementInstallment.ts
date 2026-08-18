import type { Timestamps } from '@/shared/types/Timestamps';

export type PropertyTaxAgreementInstallment = {
    id?: string;
    agreement_id?: string;
    number: number;
    due_date: string;
    amount: number;
    paid_at?: string | null;
} & Timestamps;
