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

/** What is not set up yet for a screen to be of use. */
export interface SetupNotice {
    key: string;
    is_required: boolean;
    message: string;
    url: string | null;
    button: string;
}

export interface Person {
    identification_number: string;
    name: string;
    position?: string;
}

export type FileStatus = 'open' | 'closed' | 'eliminated';
export type FileStage = 'management' | 'central' | 'historical';

/** A file as the lists show it. */
export interface ArchiveFileRow {
    id: string;
    number: string;
    series_code: string;
    series_name: string;
    dependency_code: number;
    dependency_name: string;
    subject: string;
    party_identification: string;
    party_name: string;
    support: string;
    support_label: string;
    access_level: string;
    access_label: string;
    location: string;
    box: string;
    folder: string;
    notes: string;
    opened_on: string;
    closed_on: string | null;
    first_date: string | null;
    last_date: string | null;
    documents_count: number;
    electronic_count: number;
    folios: number;
    size: number;
    status: FileStatus;
    status_label: string;
    stage: FileStage;
    stage_label: string;
    management_years: number | null;
    central_years: number | null;
    disposition: string | null;
    disposition_label: string;
    management_until: string | null;
    central_until: string | null;
}

export interface ArchiveDocumentRow {
    id: string;
    position: number;
    type: string;
    name: string;
    date: string;
    support: string;
    folios: number;
    folio_range: string;
    original_name: string;
    mime_type: string;
    is_viewable: boolean;
    size: number;
    sha256: string;
    registered_by: string;
    registered_at: string;
    withdrawn_reason: string;
}

export interface ArchiveFileDetail extends ArchiveFileRow {
    series_id: string;
    access_reason: string;
    location_id: string | null;
    index_hash: string;
    /** "ANA PEREZ (hasta el 2026-12-30)", '' while it is in its place. */
    lent_to: string;
    created_by: string;
    revision: number;
    can_manage: boolean;
    can_read: boolean;
    documents: ArchiveDocumentRow[];
    grants: (Person & { granted_by: string; granted_at: string })[];
}

/** A series a file may be opened or closed in. */
export interface SeriesOption {
    id: string;
    code: string;
    name: string;
    dependency_code: number;
    dependency_name: string;
    management_years: number;
    central_years: number;
    disposition: string;
    document_types: string[];
}

export interface ArchiveFileOptions {
    series: SeriesOption[];
    supports: Record<string, string>;
    access_levels: Record<string, string>;
    locations: PlaceOption[];
    today: string;
    max_uploads: number;
}

export interface ArchiveFileForm {
    series_id: string;
    subject: string;
    party_identification: string;
    support: string;
    access_level: string;
    access_reason: string;
    location_id: string;
    folder: string;
    notes: string;
    opened_on: string;
}

export interface Paged<T> {
    rows: T[];
    total: number;
    page: number;
    pages: number;
}

export type LoanStatus = 'requested' | 'delivered' | 'overdue' | 'returned' | 'rejected';

export interface ArchiveLoan {
    id: string;
    number: string;
    file: string;
    subject: string;
    series: string;
    dependency_name: string;
    borrower_identification: string;
    borrower_name: string;
    reason: string;
    due_on: string;
    folios: number;
    note: string;
    status: LoanStatus;
    status_label: string;
    requested_by: string;
    requested_at: string;
    delivered_by: string;
    delivered_at: string;
    finished_by: string;
    finished_at: string;
    can_attend: boolean;
    is_own: boolean;
}

export type TransferStatus = 'sent' | 'received' | 'annulled';

export interface ArchiveTransfer {
    id: string;
    number: string;
    kind: 'primary' | 'secondary';
    kind_label: string;
    dependency_name: string;
    status: TransferStatus;
    status_label: string;
    notes: string;
    finishing_note: string;
    items_count: number;
    accepted_count: number;
    sent_by: string;
    sent_at: string;
    finished_by: string;
    finished_at: string;
}

export interface TransferredFile extends ArchiveFileRow {
    /** Null until the transfer is received. */
    is_accepted: boolean | null;
    reason: string;
}

export interface ArchiveTransferDetail extends ArchiveTransfer {
    files: TransferredFile[];
    /** How many of its files the person may not see. */
    hidden: number;
}

export type EliminationStatus = 'proposed' | 'published' | 'approved' | 'executed' | 'annulled';

export interface ArchiveElimination {
    id: string;
    number: string;
    reason: string;
    status: EliminationStatus;
    status_label: string;
    published_from: string | null;
    published_until: string | null;
    published_at_place: string;
    record_number: string;
    record_date: string | null;
    method: string;
    annulment_reason: string;
    /** Without the excluded ones. */
    files_count: number;
    proposed_by: string;
    proposed_at: string;
    finished_by: string;
    finished_at: string;
}

export interface EliminationObservation {
    id: string;
    date: string;
    person: string;
    text: string;
    /** '' until it is answered. */
    answer: string;
}

export interface ArchiveEliminationDetail extends ArchiveElimination {
    files: (ArchiveFileRow & { excluded_reason: string })[];
    /** How many of its files the person may not see. */
    hidden: number;
    observations: EliminationObservation[];
    /** Electronic documents that could not be deleted from the server. */
    pending_deletion: number;
}
