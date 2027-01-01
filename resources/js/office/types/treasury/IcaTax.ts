export interface IcaOption {
    value: string | number;
    label: string;
}

export interface IcaTaxpayerSummary {
    id: string;
    identification_number: string;
    name: string;
    registration_number: string | null;
}

/** The party as the form holds it: text, empty when unknown (the server turns empty text into null). */
export interface IcaPartyForm {
    identification_type: string;
    person_type: string;
    name: string;
    business_name: string;
    first_name: string;
    middle_name: string;
    first_surname: string;
    second_surname: string;
    address: string;
    email: string;
    phone: string;
    mobile_phone: string;
    department_code: string;
    municipality_code: string;
    tax_regime: string;
}

/** The party as the server knows it. */
export type IcaParty = { [K in keyof IcaPartyForm]: string | null };

export interface IcaTaxpayerLookup {
    identification_number: string;
    source: 'ams' | 'financiero' | null;
    registered_taxpayer_id: string | null;
    party: Partial<IcaParty> | null;
}

export interface IcaTaxpayerRow extends IcaTaxpayerSummary {
    commercial_name: string | null;
    regime: string;
    regime_label: string;
    status: string;
    status_label: string;
    registered_on: string | null;
}

export interface IcaDeclarationRow {
    id: string;
    number: number | null;
    version: number;
    form_type: string;
    fiscal_year: number;
    period: number | null;
    status: string;
    status_label: string;
    taxpayer_id: string;
    taxpayer_identification: string;
    taxpayer_name: string;
    filed_on: string | null;
    total_payable: string;
}

export interface IcaFormLine {
    line: number;
    label: string;
    input: boolean;
    concept: boolean;
    overridable: boolean;
}

export interface IcaLineResult {
    line: number;
    calculated_amount: string;
    amount: string;
    explanation: Record<string, unknown>;
}

export interface IcaPaymentSlipRow {
    id: string;
    number: number;
    installment: number | null;
    status: string;
    status_label: string;
    capital: string;
    interest: string;
    total: string;
    expires_on: string;
    paid_at: string | null;
    /** Whether staff recorded its payment, and may undo it. */
    can_undo_payment: boolean;
}
