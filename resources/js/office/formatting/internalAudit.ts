import type { UiTone } from '@ideal10/stylebook';

/** The tone of the badge class that `badges` (of `types/internalAudit.ts`) gives a key; no tone in the class is neutral. */
export function badgeTone(badges: Record<string, string>, key: string): UiTone {
    return (['success', 'warning', 'danger'] as const).find((tone) => badges[key]?.endsWith(`--${tone}`)) ?? 'neutral';
}

/** A `{ value: label }` record, as the options of a select. */
export function recordOptions(record: Record<string, string>): { value: string; label: string }[] {
    return Object.entries(record).map(([value, label]) => ({ value, label }));
}
