type DateValue = undefined | null | string | number | Date;

function toValidDate(value: DateValue): Date | null {
    if (value === undefined || value === null || value === '') return null;
    const date = new Date(value);
    return Number.isNaN(date.getTime()) ? null : date;
}

function locale(): string {
    return document.documentElement.lang || 'es-CO';
}

export function formatTimestamp(value: DateValue, locales?: Intl.LocalesArgument): string {
    const date = toValidDate(value);
    if (date === null) return '—';
    return new Intl.DateTimeFormat(locales ?? locale(), {
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
    }).format(date);
}

export function formatDate(value: DateValue, locales?: Intl.LocalesArgument): string {
    const date = toValidDate(value);
    if (date === null) return '—';
    return new Intl.DateTimeFormat(locales ?? locale(), {
        day: '2-digit', month: 'long', year: 'numeric',
    }).format(date);
}
