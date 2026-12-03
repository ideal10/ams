/** A `{ value: label }` record, as the options of a select. */
export function recordOptions(record: Record<string, string>): { value: string; label: string }[] {
    return Object.entries(record).map(([value, label]) => ({ value, label }));
}
