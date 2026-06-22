type DateValue = undefined | null | string | number | Date;

function locale(): string {
    return document.documentElement.lang || 'es-CO';
}

export function formatTimestamp(value: DateValue, locales?: Intl.LocalesArgument): string {
    if (value === undefined || value === null) return 'N/A';
    return new Intl.DateTimeFormat(locales ?? locale(), {
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
    }).format(new Date(value));
}

export function formatDate(value: DateValue, locales?: Intl.LocalesArgument): string {
    if (value === undefined || value === null) return 'N/A';
    return new Intl.DateTimeFormat(locales ?? locale(), {
        day: '2-digit', month: 'long', year: 'numeric',
    }).format(new Date(value));
}
