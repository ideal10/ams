/** Rough client-side preview of Str::slug(), only to show the future URL while typing. */
export function slugPreview(value: string | null | undefined): string {
    return (value || '')
        .normalize('NFD')
        .replace(/[̀-ͯ]/g, '')
        .toLowerCase()
        .replace(/['’]/g, '')
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');
}
