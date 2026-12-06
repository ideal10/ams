export interface ActivityChange {
    attribute: string,
    old: unknown,
    new: unknown,
}

export interface ActivityRow {
    id: number,
    created_at: string | null,
    log_name: string | null,
    event: string | null,
    description: string,
    subject_type: string | null,
    subject_id: string | null,
    causer: string | null,
    is_system: boolean,
    changes: ActivityChange[],
    properties: Record<string, unknown>,
}

export interface ActivityLogFilters {
    log_name?: string | null,
    subject_type?: string | null,
    event?: string | null,
    causer_id?: string | null,
    from?: string | null,
    to?: string | null,
    property_mutation_id?: string | null,
}

export interface ActivityLogOptions {
    log_names: string[],
    events: string[],
    subject_types: { value: string, label: string }[],
    causers: { id: string, name: string }[],
}
