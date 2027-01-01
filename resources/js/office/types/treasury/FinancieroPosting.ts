import type { Option } from '@/office/types/treasury/PropertyMutation';

export type FinancieroPostingStatus = 'pending' | 'processing' | 'waiting' | 'posted' | 'failed' | 'external' | 'manual_required' | 'resolved' | 'skipped';

export type FinancieroPostingOperation = 'voucher' | 'voucher_reversal' | 'manual_booking' | 'sync' | 'audit' | 'issue' | 'annulment';

/** A decimal amount as the backend sends it, e.g. "1250.00". */
export type DecimalString = `${number}`;

export type StatusVariant = 'success' | 'danger' | 'warning' | 'secondary' | 'info' | 'primary';

/** One booking AMS owes Financiero's Contabilidad, as the postings list shows it. */
export interface FinancieroPostingRow {
    id: string;
    created_at: string | null;
    operation: FinancieroPostingOperation;
    operation_label: string;
    status: FinancieroPostingStatus;
    status_label: string;
    status_variant: StatusVariant;
    source_label: string;
    document: string;
    attempts: number;
    last_attempted_at: string | null;
    last_error: string | null;
    retryable: boolean;
    resolvable: boolean;
}

export interface FinancieroPostingAttempt {
    id: number;
    started_at: string;
    finished_at: string | null;
    outcome: 'posted' | 'failed' | 'skipped' | null;
    error: string | null;
    response: Record<string, unknown> | null;
    triggered_by: string | null;
}

export interface LedgerLine {
    fiscal_year: number | null;
    period?: number | null;
    concept: string;
    concept_code?: string | null;
    amount: DecimalString;
}

export interface FinancieroPostingDetail extends FinancieroPostingRow {
    idempotency_key: string;
    financiero_reference: Record<string, unknown> | null;
    posted_at: string | null;
    resolved_by: string | null;
    resolution_note: string | null;
    attempt_log: FinancieroPostingAttempt[];
    transaction: {
        consecutive: number;
        kind: string;
        account_id: string;
        taxpayer: string;
        lines: LedgerLine[];
    } | null;
}

export interface FinancieroPostingFilters {
    status?: FinancieroPostingStatus | null;
    operation?: FinancieroPostingOperation | null;
    source?: string | null;
    attention?: boolean | string | null;
    identification?: string | null;
    from?: string | null;
    to?: string | null;
}

export type FinancieroPostingOption<T extends string = string> = Option<T>;

/** An abono's latest posting, for the agreement screen. */
export interface PostingSummary {
    id: string;
    operation: string;
    status: FinancieroPostingStatus;
    status_label: string;
    status_variant: StatusVariant;
    retryable: boolean;
    /** The voucher's number in Financiero, which may not be the abono's. */
    voucher_number: number | null;
}

/** What an agreement charged, was paid and still owes for one fiscal year and concept. */
export interface AgreementProgressRow {
    fiscal_year: number | null;
    concept: string;
    charged: DecimalString;
    paid: DecimalString;
    outstanding: DecimalString;
}

/** A taxpayer's account for one tax in the treasury ledger. */
export interface TaxpayerAccountRow {
    id: string;
    taxpayer_identification: string;
    taxpayer_name: string | null;
    tax_type: string;
    /** Positive: owed by the taxpayer; negative: in their favor. */
    balance: DecimalString;
}

export interface TaxpayerAccountDetail extends TaxpayerAccountRow {
    credit_balance: DecimalString;
}

export interface LedgerTransaction {
    id: string;
    consecutive: number;
    kind: 'charge' | 'payment' | 'settlement' | 'reversal' | 'adjustment';
    kind_label: string;
    occurred_on: string;
    amount: DecimalString;
    notes: string | null;
    reversed: boolean;
    created_by: string | null;
    lines: LedgerLine[];
}
