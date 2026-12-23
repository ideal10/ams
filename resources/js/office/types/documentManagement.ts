export type ScheduleStatus = 'draft' | 'current' | 'historical';

export interface RetentionScheduleHeader {
    name: string;
    approval_act: string | null;
    approval_date: string | null;
    validation_act: string | null;
    validation_date: string | null;
    registry_number: string | null;
    registry_date: string | null;
    notes: string | null;
}

export interface RetentionSchedule extends RetentionScheduleHeader {
    id: string;
    number: number;
    status: ScheduleStatus;
    status_label: string;
    effective_from: string | null;
    effective_until: string | null;
    revision: number;
    series_count?: number;
}

/** A row of a retention table. */
export interface SeriesRow {
    dependency_code: number;
    dependency_name: string;
    office_code: string;
    series_code: string;
    series_name: string;
    subseries_code: string;
    subseries_name: string;
    code?: string;
    document_types: string[];
    support: string;
    management_years: number;
    central_years: number;
    disposition: string;
    procedure: string;
}

export interface Dependency {
    code: number;
    name: string;
}

export type LocationKind = 'deposit' | 'shelf' | 'tier' | 'box';

/** A place of the archive; its number is the code people type. */
export interface ArchivePlace {
    id: string;
    number: number;
    parent_id: string | null;
    archive: string;
    archive_label: string;
    kind: LocationKind;
    kind_label: string;
    code: string;
    name: string;
    label: string;
    is_active: boolean;
    path: string;
    files: number;
}

/** A place a form may pick. */
export interface PlaceOption {
    id: string;
    number: number;
    archive: string;
    kind: LocationKind;
    path: string;
}

export interface Neighbors {
    previous: number | string | null;
    next: number | string | null;
}
