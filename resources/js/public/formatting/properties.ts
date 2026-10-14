import { formatFloat, formatUnit } from './numbers';
import { rateSettingTypeLabels } from '@/shared/formatting/propertyTaxModifiers';
import type { PropertyRecord } from '@/private/types/treasury/PropertyRecord';

export function formatRateType(type: string): string {
    return rateSettingTypeLabels[type.toLowerCase()] ?? (type.charAt(0).toUpperCase() + type.slice(1));
}

export function formatRecordEconomicDestination(record: PropertyRecord): string {
    const name = record.economic_destination?.name ?? 'Sin asignar';
    const code = record.economic_destination_code;
    return code ? `${name} (${code})` : name;
}

export function formatRecordArea(record: PropertyRecord): string {
    return `${formatUnit(record.hectares, 'hectare')} - ${formatFloat(record.square_meters)} m²`;
}
