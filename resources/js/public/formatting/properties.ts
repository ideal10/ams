import { formatFloat, formatUnit } from './numbers';
import { rateSettingTypeLabels } from '@/shared/formatting/propertyTaxModifiers';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';

export function formatRateType(type: string): string {
    return rateSettingTypeLabels[type.toLowerCase()] ?? (type.charAt(0).toUpperCase() + type.slice(1));
}

export function formatRecordEconomicDestination(record: PropertyRecord): string {
    const dest = record.economic_destination_code as any;
    return `${dest?.economic_destination?.name ?? 'Sin asignar'} (${dest?.code})`;
}

export function formatRecordArea(record: PropertyRecord): string {
    return `${formatUnit(record.hectares, 'hectare')} - ${formatFloat(record.square_meters)} m²`;
}
