export type AdminCommandKind = 'artisan' | 'php' | 'script';

export type AdminCommandRunStatus = 'queued' | 'running' | 'succeeded' | 'failed';

/** One command runner run, as AdminCommandRunController presents it. */
export type AdminCommandRun = {
    id: number;
    kind: AdminCommandKind;
    command: string | null;
    arguments: string | null;
    code: string | null;
    summary: string;
    tenant: { id: string; name: string } | null;
    status: AdminCommandRunStatus;
    finished: boolean;
    exit_code: number | null;
    user: { name: string; username: string } | null;
    output: string | null;
    created_at: string;
    started_at: string | null;
    finished_at: string | null;
};
