// Name helpers for the entity editor.

const STOP_WORDS = ['de', 'del', 'la', 'el', 'los', 'las', 'y', 'e.s.p', 'esp', 's.a', 'alcaldia'];

export function normalize(value: string | null | undefined): string {
    return (value || '').normalize('NFD').replace(/[̀-ͯ]/g, '').trim().toLowerCase();
}

export function words(value: string | null | undefined): string[] {
    return normalize(value)
        .split(/[^a-z0-9.]+/)
        .filter((word) => word.length > 1 && !STOP_WORDS.includes(word));
}

export function initials(name: string | null | undefined): string {
    const parts = (name || '')
        .trim()
        .split(/\s+/)
        .filter((word) => word && !['de', 'del', 'la', 'el', 'los', 'las', 'y'].includes(word.toLowerCase()));

    return ((parts[0]?.[0] ?? '') + (parts[1]?.[0] ?? '')).toUpperCase() || '?';
}
