import { formatFloat, formatUnit } from './numbers';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';

export function formatRecordEconomicDestination(record: PropertyRecord): string {
    const dest = record.economic_destination_code as any;
    return `${dest?.economic_destination?.name ?? 'Sin asignar'} (${dest?.code})`;
}

export function formatRecordArea(record: PropertyRecord): string {
    return `${formatUnit(record.hectares, 'hectare')} - ${formatFloat(record.square_meters)} m²`;
}
