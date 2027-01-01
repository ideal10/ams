type DateValue = undefined | null | string | number | Date;

/** Timestamps are stored in UTC and always shown in the user timezone. */
const USER_TIMEZONE = 'America/Bogota';

/** A date-only string is a calendar day, not an instant, so it must not be shifted between timezones. */
function timeZoneFor(value: DateValue): string {
    return typeof value === 'string' && /^\d{4}-\d{2}-\d{2}$/.test(value) ? 'UTC' : USER_TIMEZONE;
}

/** Today where the entity is, as a date input takes it. */
export function today(): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: USER_TIMEZONE,
        year: 'numeric', month: '2-digit', day: '2-digit',
    }).format(new Date());
}

function locale(): string {
    return document.documentElement.lang || 'es-CO';
}

export function formatTimestamp(value: DateValue, locales?: Intl.LocalesArgument): string {
    if (value === undefined || value === null) return 'N/A';
    return new Intl.DateTimeFormat(locales ?? locale(), {
        timeZone: timeZoneFor(value),
        day: '2-digit', month: '2-digit', year: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
    }).format(new Date(value));
}

export function formatDay(value: DateValue, locales?: Intl.LocalesArgument): string {
    if (value === undefined || value === null) return 'N/A';
    return new Intl.DateTimeFormat(locales ?? locale(), {
        timeZone: timeZoneFor(value),
        day: '2-digit', month: 'long',
    }).format(new Date(value));
}

export function formatDate(value: DateValue, locales?: Intl.LocalesArgument): string {
    if (value === undefined || value === null) return 'N/A';
    return new Intl.DateTimeFormat(locales ?? locale(), {
        timeZone: timeZoneFor(value),
        day: '2-digit', month: 'long', year: 'numeric',
    }).format(new Date(value));
}

export function formatTime(value: DateValue, locales?: Intl.LocalesArgument): string {
    if (value === undefined || value === null) return 'N/A';
    return new Intl.DateTimeFormat(locales ?? locale(), {
        timeZone: timeZoneFor(value),
        hour: 'numeric', minute: '2-digit', second: '2-digit', hour12: false,
    }).format(new Date(value));
}

export function formatDatetime(value: DateValue, locales?: Intl.LocalesArgument): string {
    if (value === undefined || value === null) return 'N/A';
    return new Intl.DateTimeFormat(locales ?? locale(), {
        timeZone: timeZoneFor(value),
        day: '2-digit', month: 'long', year: 'numeric',
        hour: '2-digit', minute: '2-digit', second: '2-digit', hour12: false,
    }).format(new Date(value));
}

export function formatMonth(month: undefined | null | number, locales?: Intl.LocalesArgument): string {
    if (month === undefined || month === null) return 'N/A';
    return new Intl.DateTimeFormat(locales ?? locale(), { month: 'long' })
        .format(new Date(new Date().getFullYear(), month - 1, 1));
}

export function monthList(locales?: Intl.LocalesArgument): { value: number; name: string }[] {
    const loc = locales ?? locale();
    return Array.from({ length: 12 }, (_, i) => ({
        value: i + 1,
        name: new Intl.DateTimeFormat(loc, { month: 'long' })
            .format(new Date(new Date().getFullYear(), i, 1)),
    }));
}
