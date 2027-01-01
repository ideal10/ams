/** Timestamps are stored in UTC and always shown in the user timezone. */
export const USER_TIMEZONE = 'America/Bogota';

/** Today where the entity is, or so many days later, as a date input takes it. */
export function today(daysLater: number = 0): string {
    return new Intl.DateTimeFormat('en-CA', {
        timeZone: USER_TIMEZONE,
        year: 'numeric', month: '2-digit', day: '2-digit',
    }).format(new Date(Date.now() + daysLater * 86_400_000));
}
