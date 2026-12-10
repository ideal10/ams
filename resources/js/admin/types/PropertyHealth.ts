export interface PropertyHealthTenant {
    id: string;
    name: string | null;
}

export interface PropertyRepairRun {
    id: string;
    admin_id: number;
    admin_name: string;
    action_key: string;
    reason: string;
    summary: Record<string, unknown> | null;
    status: 'applied' | 'reverted';
    reverted_at: string | null;
    reverted_by_name: string | null;
    revert_reason: string | null;
    created_at: string;
}

export interface PropertyRepairSnapshot {
    sequence: number;
    table_name: string;
    row_id: string;
    operation: 'created' | 'updated' | 'deleted';
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
}

export interface PropertyRepairConflict {
    key: string;
    table: string;
    id: string;
    expected: Record<string, unknown> | null;
    actual: Record<string, unknown> | null;
}

export type CheckSeverity = 'blocking' | 'warning' | 'info';

export interface PropertyHealthCheck {
    key: string;
    title: string;
    category: string;
    severity: CheckSeverity;
    summary: string;
}

export interface PropertyHealthCategory {
    key: string;
    title: string;
    checks: PropertyHealthCheck[];
}

export interface PropertyHealthExplanation {
    what: string;
    why: string;
    today: string;
    safe_to_ignore: string;
}

export interface PropertyHealthFinding {
    subject_type: string;
    subject_id: string;
    evidence: Record<string, unknown>;
    dismissal?: FindingDismissal | null;
}

export const severityLabels: Record<CheckSeverity, string> = {
    blocking: 'Breaks something',
    warning: 'Worth a look',
    info: 'Informational',
};

export const severityClasses: Record<CheckSeverity, string> = {
    blocking: 'text-bg-danger',
    warning: 'text-bg-warning',
    info: 'text-bg-secondary',
};

export interface RepairField {
    name: string;
    label: string;
    type: 'select' | 'text';
    required: boolean;
    value?: string | null;
    suggestion?: string | null;
    help?: string;
    options?: { value: string; label: string }[];
}

export interface RepairProposal {
    key: string;
    label: string;
    description: string;
    fields: RepairField[];
}

export interface RepairPreviewChange {
    table: string;
    id: string;
    operation: 'created' | 'updated' | 'deleted';
    before: Record<string, unknown> | null;
    after: Record<string, unknown> | null;
}

export interface RepairPreviewResult {
    token: string;
    summary: Record<string, unknown>;
    counts: Record<string, { created: number; updated: number; deleted: number }>;
    changes: RepairPreviewChange[];
    truncated: boolean;
}

export interface FindingDismissal {
    reason: string;
    admin_name: string;
    created_at: string;
    changed_since: boolean;
}
