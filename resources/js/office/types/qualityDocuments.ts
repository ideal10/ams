import type { UiTone } from '@ideal10/stylebook';
export type QualityStatus = 'current' | 'in_improvement' | 'repealed';

export const QUALITY_BADGES: Record<QualityStatus, UiTone> = { current: 'success', in_improvement: 'warning', repealed: 'danger' };

export interface QualityVersionData {
    id: string;
    number: number;
    /** Empty when Financiero lost it. */
    version: string;
    approved_on: string | null;
    is_change: boolean;
    responsible_identification: string;
    responsible_name: string;
    has_file: boolean;
    /** Its file is still to be copied from Financiero. */
    is_file_pending: boolean;
    is_viewable: boolean;
    file_name: string;
}

/** A document as the list shows it, with its latest version. */
export interface QualityDocumentRow extends QualityVersionData {
    code: string;
    alternate_code: string;
    title: string;
    process_number: number | null;
    process_name: string;
    type_number: number;
    type_name: string;
    policy_name: string;
    status: QualityStatus;
    status_label: string;
    status_on: string | null;
    status_reason: string;
}

export interface QualityVersion extends QualityVersionData {
    changes: string;
    size: number;
    created_by: string;
    created_at: string;
}

export interface QualityDocumentDetail extends QualityDocumentRow {
    legacy_process: number | null;
    is_policy: boolean;
    policy_number: number | null;
    next_version: string;
    versions: QualityVersion[];
}

export interface QualityChange extends QualityVersionData {
    code: string;
    title: string;
    process_number: number | null;
    process_name: string;
    type_name: string;
    status: QualityStatus;
    status_label: string;
    changes: string;
}

export interface QualityOption {
    number: number;
    name: string;
    is_active: boolean;
}

export interface QualityProcessOption extends QualityOption {
    prefix: string;
}

export interface QualityTypeOption extends QualityProcessOption {
    is_policy: boolean;
}

/** An active process as the map shows it. */
export interface MapProcess {
    number: number;
    name: string;
    prefix: string;
    classification: string;
    dependency_name: string;
    owner_name: string;
    documents: number;
}
