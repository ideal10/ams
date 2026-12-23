import type { UiTone } from '@ideal10/stylebook';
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

export type AuditStatus = 'planning' | 'execution' | 'communication' | 'issued' | 'closed' | 'annulled';

/** A user who may be in a team. */
export interface Auditor {
    id: string;
    name: string;
}

export interface AuditRow {
    id: string;
    number: string;
    title: string;
    unit_name: string;
    dependency_name: string;
    auditee_name: string;
    status: AuditStatus;
    status_label: string;
    starts_on: string;
    ends_on: string;
    is_late: boolean;
    team: string;
}

/** What both internal control and who is audited see. */
export interface AuditSummary extends AuditRow {
    auditee_identification: string;
    objective: string | null;
    scope: string | null;
    criteria: string | null;
    scope_limitation: string | null;
    period_from: string | null;
    period_until: string | null;
    opening_on: string | null;
    improvement_plan: string | null;
    improvement_plan_status: string | null;
    preliminary_on: string | null;
    answers_until: string | null;
    commitment_signed_by: string;
    commitment_signed_at: string | null;
    representation_signed_by: string;
    representation_signed_at: string | null;
}

export interface TeamMember extends Auditor {
    is_lead: boolean;
    declared_at: string | null;
    conflict: string;
}

export interface AuditRisk {
    id: string;
    number: number;
    description: string;
    probability: number;
    impact: number;
    control: string;
    design: Record<string, string>;
    design_rating: number;
    /** Its control is designed well enough to test how it works. */
    is_testable: boolean;
}

export interface AuditDocument {
    id: string;
    name: string;
    size: number;
    is_viewable: boolean;
    uploaded_by: string;
    uploaded_at: string | null;
}

export interface InformationRequest {
    id: string;
    number: number;
    description: string;
    due_on: string;
    status: 'open' | 'answered' | 'returned' | 'accepted';
    status_label: string;
    is_pending: boolean;
    is_late: boolean;
    answer: string | null;
    return_reason: string;
    requested_by: string;
    answered_by: string;
    answered_at: string | null;
    documents: AuditDocument[];
}

export interface AuditFinding {
    id: string;
    number: number;
    /** Only internal control knows it. */
    test?: string | null;
    test_number?: number | null;
    status: 'draft' | 'communicated' | 'confirmed' | 'withdrawn';
    status_label: string;
    title: string;
    criterion: string;
    condition: string;
    cause: string;
    effect: string;
    recommendation: string;
    probability: number;
    impact: number;
    is_materialized: boolean;
    criticality: 'very_low' | 'low' | 'medium' | 'high' | 'very_high';
    criticality_label: string;
    response: string | null;
    is_accepted: boolean | null;
    responded_by: string;
    responded_at: string | null;
    decision_reason: string;
    decided_by: string;
    decided_at: string | null;
    documents: AuditDocument[];
}

export interface AuditTest {
    id: string;
    number: number;
    name: string;
    criterion: string;
    procedure: string;
    risk: string | null;
    risk_number: number | null;
    kind: 'operation' | 'substantive';
    kind_label: string;
    sampling: 'all' | 'statistical' | 'judgement';
    sampling_label: string;
    population: string;
    sample: string;
    sampling_reason: string;
    assigned_to: string;
    assignee: string;
    due_on: string | null;
    result: 'pending' | 'satisfactory' | 'exception' | 'not_applicable';
    result_label: string;
    sources: string;
    details: string | null;
    conclusion: string | null;
    finished_by: string;
    finished_at: string | null;
    reviewed_by: string;
    reviewed_at: string | null;
    review_note: string;
    documents: AuditDocument[];
}

export interface AuditDetail extends AuditSummary {
    delegate_identification: string;
    delegate_name: string;
    understanding: string | null;
    control_threshold: number;
    annulment_reason: string;
    programme_approved_by: string;
    programme_approved_at: string | null;
    members: TeamMember[];
    risks: AuditRisk[];
    tests: AuditTest[];
    requests: InformationRequest[];
    findings: AuditFinding[];
    reports: AuditReport[];
    documents: AuditDocument[];
}

export interface AuditReport {
    id: string;
    version: number;
    strengths: string | null;
    result: string;
    conclusion: string | null;
    benefit: string | null;
    /** Finding id => its summary, for the executive report. */
    summaries: Record<string, string>;
    without_plan_reason: string;
    recipients: string;
    correction_reason: string;
    issued_by: string;
    /** Null while it is a draft. */
    issued_at: string | null;
}

export interface ControlAttribute {
    key: string;
    label: string;
    options: { key: string; label: string; points: number }[];
}

export interface AuditOptions {
    controlAttributes: ControlAttribute[];
    testKinds: Record<string, string>;
    samplings: Record<string, string>;
    results: Record<string, string>;
    reportResults: Record<string, string>;
    maxUploads: number;
    today: string;
}

export const AUDIT_BADGES: Record<AuditStatus, UiTone> = {
    planning: 'warning', execution: 'warning', communication: 'warning', issued: 'success', closed: 'success', annulled: 'danger',
};

export const REQUEST_BADGES: Record<InformationRequest['status'], UiTone> = { open: 'warning', answered: 'warning', returned: 'danger', accepted: 'success' };
export const RESULT_BADGES: Record<AuditTest['result'], UiTone> = { pending: 'neutral', satisfactory: 'success', exception: 'danger', not_applicable: 'neutral' };
export const FINDING_BADGES: Record<AuditFinding['status'], UiTone> = { draft: 'neutral', communicated: 'warning', confirmed: 'danger', withdrawn: 'success' };
export const CRITICALITY_BADGES: Record<AuditFinding['criticality'], UiTone> = { very_low: 'success', low: 'success', medium: 'warning', high: 'danger', very_high: 'danger' };

/** The parts of a finding, in the order the guide writes them. */
export const FINDING_PARTS = { criterion: 'Criterio', condition: 'Condición', cause: 'Causa', effect: 'Efecto', recommendation: 'Recomendación' } as const;

export interface LegalReport {
    id: string;
    name: string;
    legal_basis: string;
    addressee: string;
    is_published: boolean;
    kind_notes: string;
    period: string;
    due_on: string | null;
    done_on: string | null;
    url: string;
    notes: string;
    not_applicable_reason: string;
    state: 'overdue' | 'soon' | 'pending' | 'undated' | 'delivered' | 'late' | 'not_applicable';
    state_label: string;
    delivered_by: string;
    documents: AuditDocument[];
}

export interface LegalReportKind {
    number: number;
    name: string;
    legal_basis: string;
    addressee: string;
    frequency: 'annual' | 'semiannual' | 'quarterly' | 'occasional';
    frequency_label: string;
    /** One for each period: MM-DD, MM-V3 for the third Friday, or empty. */
    due_days: string[];
    is_published: boolean;
    notes: string;
    is_active: boolean;
}

export const LEGAL_BADGES: Record<LegalReport['state'], UiTone> = {
    overdue: 'danger', soon: 'warning', pending: 'neutral', undated: 'warning', delivered: 'success', late: 'success', not_applicable: 'neutral',
};

export interface ImprovementPlanRow {
    id: string;
    number: string;
    source: string;
    source_label: string;
    source_reference: string;
    unit_name: string;
    responsible_name: string;
    status: 'draft' | 'submitted' | 'approved' | 'closed';
    status_label: string;
    actions_count: number;
    verified_count: number;
    overdue_count: number;
}

export interface ActionProgress {
    id: string;
    date: string;
    percent: number;
    description: string;
    author: string;
    created_at: string | null;
    documents: AuditDocument[];
}

export interface ImprovementAction {
    id: string;
    number: number;
    finding: string | null;
    finding_code: string;
    finding_description: string;
    risk: string;
    cause: string;
    kind: string;
    kind_label: string;
    action: string;
    goal: string;
    indicator: string;
    responsible_identification: string;
    responsible_name: string;
    starts_on: string;
    ends_on: string;
    long_term_reason: string;
    status: 'open' | 'overdue' | 'reported' | 'effective' | 'effective_late' | 'ineffective';
    status_label: string;
    done_on: string | null;
    percent: number;
    change_status: '' | 'requested' | 'approved' | 'rejected';
    change_ends_on: string | null;
    change_action: string | null;
    change_reason: string;
    change_record: string;
    original_ends_on: string | null;
    goal_percent: number | null;
    is_recurrent: boolean | null;
    effectiveness: number | null;
    verification: string | null;
    verified_by: string;
    verified_at: string | null;
    progress: ActionProgress[];
    can_execute: boolean;
}

export interface ImprovementPlanDetail extends Omit<ImprovementPlanRow, 'actions_count' | 'verified_count' | 'overdue_count'> {
    responsible_identification: string;
    delegate_identification: string;
    delegate_name: string;
    /** Number of the audit it comes from. */
    audit: string | null;
    formulated_on: string;
    return_reason: string;
    opinion: string | null;
    opinion_by: string;
    opinion_at: string | null;
    approval_record: string;
    approved_on: string | null;
    can_formulate: boolean;
    findings: { id: string; number: number; title: string; cause: string; recommendation: string; criticality_label: string; has_action: boolean }[];
    actions: ImprovementAction[];
}

export const PLAN_BADGES: Record<ImprovementPlanRow['status'], UiTone> = { draft: 'warning', submitted: 'warning', approved: 'neutral', closed: 'success' };
export const ACTION_BADGES: Record<ImprovementAction['status'], UiTone> = {
    open: 'neutral', overdue: 'danger', reported: 'warning', effective: 'success', effective_late: 'success', ineffective: 'danger',
};
