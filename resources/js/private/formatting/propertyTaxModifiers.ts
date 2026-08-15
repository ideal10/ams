import { formatMonth } from '@/private/formatting/dates';
import type { PropertyTaxConceptRate } from '@/private/types/treasury/settings/PropertyTaxConceptRate';

export {
    filterTypeLabels,
    filterTypeShortLabels,
    capTypeLabels,
    capTypeShortLabels,
    rateSettingTypeLabels,
    buildFilterDetail,
    buildCapDetail,
    buildRateValueLabel,
    buildRateExplanationLines,
    buildCapAndMinValueLines,
} from '@/shared/formatting/propertyTaxModifiers';
export type { PropertyTaxModifierLookups } from '@/shared/formatting/propertyTaxModifiers';

/**
 * A rate's applicability window is optional/exceptional — most rates are
 * differentiated by filters, not by time, and simply apply indefinitely.
 * Settings-only (the "vigencia" concept only shows up in the Concept/Rate
 * admin UI, not the citizen-facing or invoice-preview liquidation tables).
 */
export function buildRatePeriodDetail(rate: Pick<PropertyTaxConceptRate, 'applies_from_year' | 'applies_to_year' | 'applies_from_month'>): string {
    if (rate.applies_from_year === null) {
        return 'Sin restricción de vigencia';
    }

    const range = rate.applies_to_year
        ? `${rate.applies_from_year} – ${rate.applies_to_year}`
        : `Desde ${rate.applies_from_year}`;

    return `${range} (${formatMonth(rate.applies_from_month).slice(0, 3)})`;
}
