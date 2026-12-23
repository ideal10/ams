import type { Dependency } from '@/office/types/documentManagement';

/** Who answers for something, as the server keeps it. */
export interface Responsible {
    dependency_code: number | null;
    dependency_name: string;
    owner_identification: string;
    owner_name: string;
}

export interface QualityProcess extends Responsible {
    id: string;
    number: number;
    name: string;
    prefix: string;
    is_active: boolean;
    classification: string;
    classification_label: string;
}

export type UnitKind = 'process' | 'dependency' | 'project' | 'system' | 'plan' | 'other';

/** Something internal control may audit. */
export interface AuditUnit extends Responsible {
    id: string;
    number: number;
    name: string;
    kind: UnitKind;
    kind_label: string;
    process_class: string;
    legal_basis: string;
    last_audited_on: string | null;
    notes: string;
    is_active: boolean;
    is_auditable: boolean;
}

export type { Dependency };
