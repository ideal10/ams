import type { AdminCommandRunStatus } from '@/admin/types/models/AdminCommandRun';

/** Badge colour per run status (kept here so Tailwind sees the classes). */
export const runStatusStyles: Record<AdminCommandRunStatus, string> = {
    queued: 'bg-slate-100 text-slate-600 ring-slate-200',
    running: 'bg-sky-50 text-sky-700 ring-sky-200',
    succeeded: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    failed: 'bg-red-50 text-red-700 ring-red-200',
};

/** Translation keys of the run statuses. */
export const runStatusLabels: Record<AdminCommandRunStatus, string> = {
    queued: 'En cola',
    running: 'Ejecutando',
    succeeded: 'Terminado',
    failed: 'Falló',
};

const dateFormat = new Intl.DateTimeFormat('es-CO', { dateStyle: 'medium', timeStyle: 'medium', timeZone: 'America/Bogota' });

/** A run timestamp for the tables, or a dash. */
export function formatRunTime(value: string | null): string {
    return value ? dateFormat.format(new Date(value)) : '—';
}
