import { formatFloat, formatUnit } from './numbers';
import type { PropertyRecord } from '@/office/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/office/types/treasury/PropertyOwner';

export function formatMainOwner(owner?: PropertyOwner | null): string {
    if (!owner) return '—';
    return `${owner.identification_number} - ${owner.name}`;
}

export function formatRecordEconomicDestination(record: PropertyRecord): string {
    const name = record.economic_destination?.name ?? 'Sin asignar';
    const code = record.economic_destination_code;
    return code ? `${name} (${code})` : name;
}

export function formatRecordArea(record: PropertyRecord): string {
    return `${formatUnit(record.hectares, 'hectare')} - ${formatFloat(record.square_meters)} m²`;
}

/**
 * Fiscal years as a compact list, collapsing consecutive runs into ranges:
 * [2018, 2019, 2020, 2024] -> "2018–2020, 2024".
 */
export function formatYears(years?: ReadonlyArray<number | string> | null): string {
    const sorted = [...new Set((years ?? []).map(Number))].sort((a, b) => a - b);
    if (sorted.length === 0) return '—';

    const ranges: string[] = [];
    let start = sorted[0];
    let end = sorted[0];
    for (const year of sorted.slice(1)) {
        if (year === end + 1) {
            end = year;
            continue;
        }
        ranges.push(start === end ? `${start}` : `${start}–${end}`);
        start = end = year;
    }
    ranges.push(start === end ? `${start}` : `${start}–${end}`);

    return ranges.join(', ');
}
