import { formatFloat, formatUnit } from './numbers';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';

const RATE_TYPE_ES: Record<string, string> = {
    property: 'Predial',
    fire_department: 'Bomberil',
    environmental: 'Ambiental',
    street_lighting: 'Alumbrado Público'
};

export function formatRateType(type: string): string {
    return RATE_TYPE_ES[type.toLowerCase()] ?? (type.charAt(0).toUpperCase() + type.slice(1));
}

export function formatRecordEconomicDestination(record: PropertyRecord): string {
    const dest = record.economic_destination_code as any;
    return `${dest?.economic_destination?.name ?? 'Sin asignar'} (${dest?.code})`;
}

export function formatRecordArea(record: PropertyRecord): string {
    return `${formatUnit(record.hectares, 'hectare')} - ${formatFloat(record.square_meters)} m²`;
}
