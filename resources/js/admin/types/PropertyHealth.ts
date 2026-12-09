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
