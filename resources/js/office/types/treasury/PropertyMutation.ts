export type PropertyMutationStatus = 'draft' | 'applied' | 'annulled';

export type PropertyMutationOperation = 'cancel' | 'inscribe';

export interface Option<T = string> {
    value: T;
    label: string;
}

export interface PropertyMutationLineOwnerInput {
    order: number;
    name: string;
    identification_type: string;
    identification_number: string;
    is_main: boolean;
}

export interface PropertyMutationLineInput {
    operation: PropertyMutationOperation;
    cadastral_code: string;
    fiscal_year: number | null;
    address: string | null;
    appraisal_value: string | null;
    hectares: number | string | null;
    square_meters: number | string | null;
    built_area: number | string | null;
    stratum: number | null;
    rate_per_mille: number | string | null;
    property_type_id: number | null;
    economic_destination_code: string | null;
    economic_destination_id: number | null;
    owners: PropertyMutationLineOwnerInput[];
}

export interface PropertyMutationLine extends PropertyMutationLineInput {
    id: string;
    position: number;
    operation_label: string;
    property_id: string | null;
}

export interface PropertyYearSnapshot {
    exists: boolean;
    trashed: boolean;
    record: (Omit<PropertyMutationLineInput, 'operation' | 'cadastral_code' | 'fiscal_year' | 'owners'> & {
        paid_at: string | null;
        settled_at: string | null;
    }) | null;
    owners: PropertyMutationLineOwnerInput[];
}

export interface PropertyMutationEffect {
    id: number;
    action: string;
    action_label: string;
    subject: string;
    subject_id: string;
    from_record_id: string | null;
}

export interface PropertyMutationShowLine extends PropertyMutationLine {
    property_type: { id: number; name: string; code: string } | null;
    economic_destination: { id: number; name: string } | null;
    before: PropertyYearSnapshot;
    effects: PropertyMutationEffect[];
}

export interface PropertyMutationIssue {
    id: number;
    line_id: string | null;
    severity: 'error' | 'warning';
    code: string;
    message: string;
    acknowledged_at: string | null;
}

export interface PropertyMutation {
    id: string;
    consecutive: number;
    status: PropertyMutationStatus;
    status_label: string;
    document_filename: string | null;
    document_path: string | null;
    ip: string | null;
    applied_at: string | null;
    annulled_at: string | null;
    validated_at: string | null;
    created_at: string;
    creator: { id: string; name: string } | null;
    applier: { id: string; name: string } | null;
    annuller: { id: string; name: string } | null;
}

export interface PropertyMutationListItem {
    id: string;
    consecutive: number;
    status: PropertyMutationStatus;
    lines_count: number;
    document_filename: string | null;
    created_at: string;
    applied_at: string | null;
    creator: { id: string; name: string } | null;
    applier: { id: string; name: string } | null;
}

export interface PropertyMutationFormOptions {
    operations: Option<PropertyMutationOperation>[];
    idTypes: Option[];
    propertyTypes: { id: number; name: string; code: string }[];
    economicDestinations: { id: number; name: string }[];
}

export const propertyMutationStatusVariants: Record<PropertyMutationStatus, 'secondary' | 'success' | 'danger'> = {
    draft: 'secondary',
    applied: 'success',
    annulled: 'danger',
};

export function emptyPropertyMutationLine(operation: PropertyMutationOperation = 'inscribe', cadastralCode = '', fiscalYear: number | null = new Date().getFullYear()): PropertyMutationLineInput {
    return {
        operation,
        cadastral_code: cadastralCode,
        fiscal_year: fiscalYear,
        address: null,
        appraisal_value: null,
        hectares: null,
        square_meters: null,
        built_area: null,
        stratum: null,
        rate_per_mille: null,
        property_type_id: null,
        economic_destination_code: null,
        economic_destination_id: null,
        owners: operation === 'inscribe' ? [emptyPropertyMutationOwner(1)] : [],
    };
}

export function emptyPropertyMutationOwner(order: number): PropertyMutationLineOwnerInput {
    return { order, name: '', identification_type: 'cc', identification_number: '', is_main: order === 1 };
}
