/** Y-m-d → d/m/Y, without going through a time zone. */
export function shortDate(date: string | null | undefined): string {
    const [year, month, day] = String(date ?? '').slice(0, 10).split('-');

    return year && month && day ? `${day}/${month}/${year}` : '';
}

/** Lower case and without accents, to compare what is searched. */
export function plain(text: unknown): string {
    return String(text ?? '').normalize('NFD').replace(/[\u0300-\u036f]/g, '').toLowerCase().trim();
}

export function counted(count: number, one: string, many = `${one}s`): string {
    return `${count} ${count === 1 ? one : many}`;
}

export function fileSize(bytes: number): string {
    return bytes >= 1048576 ? `${(bytes / 1048576).toFixed(1)} MB` : `${Math.max(1, Math.round(bytes / 1024))} KB`;
}
