export type TransactionStatus =
    | 'created'
    | 'processing'
    | 'succeeded'
    | 'declined'
    | 'error'
    | 'cancelled'
    | 'expired'
    | 'awaiting_payment';

/** An online payment as `ElectronicPaymentPresenter` sends it to the list. */
export interface ElectronicPaymentRow {
    id: string;
    created_at: string | null;
    processed_at: string | null;
    status: TransactionStatus;
    status_label: string;
    kind: string;
    kind_label: string;
    provider: string | null;
    ticket: string | null;
    cus: string | null;
    amount: string;
    concept: string | null;
    taxpayer: string | null;
    cadastral_code: string | null;
}

/** The AMS invoice it pays. */
export interface ElectronicPaymentDocument {
    type: 'invoice' | 'authorized_invoice';
    id: string;
    property_id: string | null;
    consecutive: number;
    years: number[];
    due_date: string | null;
    paid_at: string | null;
    annulled_at: string | null;
}

export interface ElectronicPaymentEvent {
    id: number;
    at: string | null;
    label: string;
    failed: boolean;
    detail: string | null;
}

export interface ElectronicPaymentDetail extends ElectronicPaymentRow {
    currency: string | null;
    external_reference: string | null;
    document: ElectronicPaymentDocument | null;
    /** The declaration whose payment slip it pays. */
    ica_declaration_id: string | null;
    history: ElectronicPaymentEvent[];
}
