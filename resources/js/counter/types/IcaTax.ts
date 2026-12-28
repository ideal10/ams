export interface IcaPortalOption {
    value: string;
    label: string;
    is_withholding?: boolean;
}

export interface IcaPortalTaxpayer {
    id: string;
    identification_number: string;
    name: string;
    commercial_name?: string | null;
    registration_number?: string | null;
    regime_label?: string;
    status_label?: string;
    role?: string;
    is_withholding_agent?: boolean;
    is_self_withholder?: boolean;
}

export interface IcaPortalDeclarationRow {
    id: string;
    number: number | null;
    form_type: string;
    fiscal_year: number;
    period: number | null;
    version: number;
    status: string;
    status_label: string;
    filed_on: string | null;
    total_payable: string;
    open_slip: number | null;
}

export interface IcaPortalRequestRow {
    id: string;
    identification: string;
    name: string;
    status: string;
    status_label: string;
    review_note: string | null;
    created_at: string;
}

export interface IcaPortalLine {
    line: number;
    label: string;
    amount?: string;
}

export interface IcaPortalSlip {
    id: string;
    number: number | null;
    installment: number | null;
    status: string;
    status_label: string;
    total: string;
    expires_on: string;
    paid_at: string | null;
    can_download: boolean;
}

export interface IcaPortalDeclaration {
    id: string;
    number: number | null;
    form_type: string;
    fiscal_year: number;
    period: number | null;
    version: number;
    status: string;
    status_label: string;
    is_draft: boolean;
    can_edit: boolean;
    is_in_force: boolean;
    filed_on: string | null;
    total_payable: string;
    lines: IcaPortalLine[];
    withholdings: { identification: string; name: string; amount: string }[];
    signatures: { signer_name: string; role: string; signed_at: string }[];
    payment_slips: IcaPortalSlip[];
}

export interface IcaPortalDraft {
    id: string;
    form_type: string;
    fiscal_year: number;
    period: number | null;
    activity_type: string;
    installments: number;
    amounts: Record<string, string>;
    activities: { economic_activity_id: number; income: string }[];
    withholdings: { identification: string; name: string; amount: string }[];
}

/** One line of the printed form (8 to 40); `editable` lines are the ones the taxpayer types. */
export interface IcaSheetLine {
    line: number;
    label: string;
    editable: boolean;
}

/** Section A of the printed form (rows 1 to 7), read-only. */
export interface IcaTaxpayerSheet {
    name: string;
    identification_type: string;
    identification_number: string;
    verification_digit: string | null;
    person_type: string;
    address: string | null;
    department_code: string | null;
    municipality_code: string | null;
    phone: string | null;
    email: string | null;
    establishments: number;
}

/** What the engine works out for one activity row of line 17. */
export interface IcaActivityPreview {
    economic_activity_id: number | null;
    rate_per_mil: string;
    tax: string;
}

/** The answer of `declarations.preview`. */
export interface IcaPortalPreview {
    lines: IcaPortalLine[];
    activities?: IcaActivityPreview[];
    due_on?: string | null;
    total: string;
}

export interface IcaPortalActivityRow {
    economic_activity_id: number | null;
    income: string;
}

export interface IcaPortalFormProps {
    taxpayer: IcaPortalTaxpayer;
    declaration: IcaPortalDraft | null;
    formTypes: IcaPortalOption[];
    activityTypes: IcaPortalOption[];
    activities: { id: number; code: string; name: string }[];
    lines: IcaPortalLine[];
    sheetLines: IcaSheetLine[];
    taxpayerSheet: IcaTaxpayerSheet;
    maxYear: number;
}

export interface IcaVerification {
    number: number | null;
    form_type: string;
    fiscal_year: number;
    period: number | null;
    version: number;
    taxpayer_name: string;
    taxpayer_identification: string;
    filed_on: string | null;
    total_payable: string;
    status_label: string;
    is_in_force: boolean;
    is_voided: boolean;
}
