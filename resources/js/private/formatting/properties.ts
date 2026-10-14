import { formatFloat, formatUnit } from './numbers';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';
import type { PropertyOwner } from '@/private/types/treasury/PropertyOwner';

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
