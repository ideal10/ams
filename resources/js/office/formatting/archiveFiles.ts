import type { UiTone } from '@ideal10/stylebook';
import { counted, plain } from '@/office/formatting/archive';
import type { EliminationStatus, FileStatus, SeriesOption, TransferStatus } from '@/office/types/documentManagement';

export const FILE_BADGES: Record<FileStatus, UiTone> = { open: 'success', closed: 'neutral', eliminated: 'danger' };

export const TRANSFER_BADGES: Record<TransferStatus, UiTone> = { sent: 'warning', received: 'success', annulled: 'danger' };

export const ELIMINATION_BADGES: Record<EliminationStatus, UiTone> = { proposed: 'warning', published: 'neutral', approved: 'neutral', executed: 'success', annulled: 'danger' };

const DISPOSITIONS: Record<string, string> = { CT: 'conservación total', S: 'selección', E: 'eliminación' };

/** "2 años en gestión, 3 años en central y selección". */
export function retentionOf(series: SeriesOption): string {
    return `${counted(series.management_years, 'año')} en gestión, ${counted(series.central_years, 'año')} en central y ${DISPOSITIONS[series.disposition] ?? series.disposition}`;
}

const words = (text: string) => plain(text).replace(/[^a-z0-9]+/g, ' ').trim();

/** Y-m-d, or '' when there is no such day. */
function dayOf(year: string, month: string, day: string): string {
    const text = `${year}-${month}-${day}`;
    const date = new Date(`${text}T00:00:00Z`);

    return /^(19|20)/.test(year) && !Number.isNaN(date.getTime()) && date.toISOString().slice(0, 10) === text ? text : '';
}

/** The date written in the name, and that text. Eight digits together only count at the start: elsewhere they may be any number. */
function findDate(name: string): { date: string; text: string } {
    const shapes: [RegExp, (match: RegExpMatchArray) => string][] = [
        [/(?<!\d)(\d{4})([-_. ])(\d{2})\2(\d{2})(?!\d)/, (match) => dayOf(match[1], match[3], match[4])],
        [/(?<!\d)(\d{2})([-_. ])(\d{2})\2(\d{4})(?!\d)/, (match) => dayOf(match[4], match[3], match[1])],
        [/^(\d{4})(\d{2})(\d{2})(?!\d)/, (match) => dayOf(match[1], match[2], match[3])],
    ];
    for (const [shape, read] of shapes) {
        const match = name.match(shape);
        const date = match ? read(match) : '';
        if (match && date) {
            return { date, text: match[0] };
        }
    }

    return { date: '', text: '' };
}

/** The type of the series the name mentions first; the longest one if several start there. Or the only one that starts as the name does. */
function findType(name: string, types: string[]): string {
    const searched = ` ${words(name)} `;
    const mentioned = types.map((type) => ({ type, place: words(type) ? searched.indexOf(` ${words(type)} `) : -1 })).filter(({ place }) => place >= 0);
    if (mentioned.length) {
        return mentioned.sort((a, b) => a.place - b.place || b.type.length - a.type.length)[0].type;
    }
    const start = searched.replace(/ \d+(?= )/g, '').trim();
    const similar = start ? types.filter((type) => `${words(type)} `.startsWith(`${start} `)) : [];

    return similar.length === 1 ? similar[0] : '';
}

/**
 * What the name of a chosen file says of its document, to propose it in the
 * form: "03 2018-02-15 Contrato 015.pdf" is "Contrato 015", of 2018-02-15.
 * The person reviews it before saving. A date after `today` is not proposed.
 */
export function readFileName(fileName: string, types: string[], today: string): { name: string; date: string; type: string } {
    const original = fileName.replace(/\.[^.]+$/, '').trim();
    const { date, text } = findDate(original);
    // The order number goes away only when it is surely one: "01 …", or right before the date.
    const withoutDate = original.replace(text, '\n').replace(/^\d{1,3}[\s._-]*\n/, '').replace('\n', ' ').trim();
    const name = withoutDate.replace(/^0\d{0,2}[\s._-]+/, '').replace(/_/g, ' ').replace(/\s+/g, ' ').replace(/^[\s.-]+|[\s.-]+$/g, '') || original;

    return { name, date: date <= today ? date : '', type: findType(name, types) };
}
