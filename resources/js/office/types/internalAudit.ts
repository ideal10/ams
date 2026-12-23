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

export interface AuditPlanSummary {
    id: string;
    year: number;
    status: 'draft' | 'approved';
    status_label: string;
    approval_record: string;
    approved_on: string | null;
    pending_changes: number;
    activities_count: number;
    finished_count: number;
}

export interface Criterion {
    key: string;
    name: string;
    weight: number;
}

/** How critical a unit is for the plan of a year. */
export interface UnitRating {
    unit_id: string;
    unit: number;
    name: string;
    legal_basis: string;
    last_audited_on: string | null;
    scores: Record<string, number>;
    criticality: string | null;
    level: 'extreme' | 'high' | 'medium' | 'low' | 'very_low' | null;
    level_label: string;
    years: number | null;
    is_due: boolean;
    is_planned: boolean;
}

export interface PlanActivity {
    id: string;
    number: number;
    kind: string;
    kind_label: string;
    unit: number | null;
    unit_name: string;
    name: string;
    responsible: string;
    starts_on: string;
    ends_on: string;
    auditor_days: number;
    done_on: string | null;
    result: string;
    cancelled_reason: string;
    change_reason: string;
    is_change_pending: boolean;
    change_record: string;
    change_approved_on: string | null;
    state: 'planned' | 'running' | 'overdue' | 'done' | 'cancelled';
    state_label: string;
}

export interface AuditPlanDetail extends Omit<AuditPlanSummary, 'activities_count' | 'finished_count'> {
    objective: string;
    scope: string;
    criteria: Criterion[];
    auditors: number;
    business_days: number;
    deductions: Record<string, number>;
    deficit_note: string;
    ratings: UnitRating[];
    activities: PlanActivity[];
    capacity: { total: number; deducted: number; available: number; needed: number; balance: number };
    warnings: string[];
}
