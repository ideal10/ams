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

/** An artisan command's argument or option, for the script editor (AdminCommandRunner::commandHelp()). */
export type CommandHelpArgument = {
    name: string;
    description: string;
    required: boolean;
    is_array: boolean;
    default: unknown;
};

export type CommandHelpOption = {
    name: string;
    shortcut: string | null;
    description: string;
    accepts_value: boolean;
    required: boolean;
    is_array: boolean;
    default: unknown;
};

/** What the script editor knows about one available artisan command. */
export type CommandHelp = {
    name: string;
    description: string;
    arguments: CommandHelpArgument[];
    options: CommandHelpOption[];
};

/** What the script editor and its insert panel can put into a script. */
export type ScriptVocabulary = {
    help: CommandHelp[];
    tenants: { id: string; name: string }[];
    entities: { slug: string; name: string; tenant_id: string | null }[];
    features: { value: string; label: string }[];
};
