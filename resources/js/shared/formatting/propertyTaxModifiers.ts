import { formatCurrency } from '@/shared/formatting/numbers';
import type { PropertyTaxConceptRateFilter } from '@/private/types/treasury/settings/PropertyTaxConceptRateFilter';
import type { PropertyTaxConceptCap } from '@/private/types/treasury/settings/PropertyTaxConceptCap';
import type { PropertyTaxConceptRate } from '@/private/types/treasury/settings/PropertyTaxConceptRate';
import type { PropertyTaxAssessmentDetail } from '@/private/types/treasury/PropertyTaxAssessmentDetail';

export const filterTypeLabels: Record<string, string> = {
    stratum_matches: 'Estrato coincide',
    property_type_matches: 'Tipo de predio',
    economic_destination_matches: 'Destino económico',
    economic_destination_code_matches: 'Código de destino económico',
    appraisal_in_fiscal_unit_range: 'Avalúo en rango de unidad fiscal',
};

export const filterTypeShortLabels: Record<string, string> = {
    stratum_matches: 'Estrato',
    property_type_matches: 'Tipo predio',
    economic_destination_matches: 'Destino econ.',
    economic_destination_code_matches: 'Código destino',
    appraisal_in_fiscal_unit_range: 'Rango UF',
};

export const capTypeLabels: Record<string, string> = {
    prev_amount_percentage: '% monto anterior',
    prev_amount_percentage_increase: '% incremento',
    law44_of_1990: 'Ley 44 de 1990',
    law1995_of_2019: 'Ley 1995 de 2019',
};

export const capTypeShortLabels: Record<string, string> = {
    prev_amount_percentage: '% monto ant.',
    prev_amount_percentage_increase: '% incremento',
    law44_of_1990: 'Ley 44/90',
    law1995_of_2019: 'Ley 1995/19',
};

export const rateSettingTypeLabels: Record<string, string> = {
    property: 'Predial',
    fire_department: 'Bomberos',
    environmental: 'Ambiental',
    street_lighting: 'Alumbrado Público',
};

export type PropertyTaxModifierLookups = {
    propertyTypes: { id: number; name: string; code: string }[];
    economicDestinations: { id: number; name: string }[];
    fiscalUnitRanges: { id: number; name: string }[];
};

export function buildFilterDetail(f: PropertyTaxConceptRateFilter, lookups: PropertyTaxModifierLookups): string {
    const values = f.values as (string | number)[];
    switch (f.type) {
        case 'stratum_matches':
            return 'Estratos: ' + values.join(', ');
        case 'property_type_matches':
            return values
                .map((id) => lookups.propertyTypes.find((pt) => pt.id === id)?.name ?? String(id))
                .join(', ');
        case 'economic_destination_matches':
            return values
                .map((id) => lookups.economicDestinations.find((d) => d.id === id)?.name ?? String(id))
                .join(', ');
        case 'economic_destination_code_matches':
            return 'Códigos: ' + values.join(', ');
        case 'appraisal_in_fiscal_unit_range':
            return values
                .map((id) => lookups.fiscalUnitRanges.find((r) => r.id === id)?.name ?? String(id))
                .join(', ');
        default:
            return values.join(', ');
    }
}

export function buildCapDetail(c: PropertyTaxConceptCap): string {
    const values = c.values as number[];
    if (c.type === 'prev_amount_percentage' || c.type === 'prev_amount_percentage_increase') {
        return 'Porcentaje: ' + (values[0] ?? '—') + '%';
    }
    return 'Sin parámetros adicionales';
}

/**
 * Renders a rate's value with its divisor wording ("5 x mil", "10 %"). Built
 * as a single string (rather than adjacent template nodes) so the space
 * between value and label can't be swallowed by Vue's whitespace condensing.
 */
export function buildRateValueLabel(
    rate: Pick<PropertyTaxConceptRate, 'value' | 'divisor' | 'divisor_label'> | null | undefined,
    formatValue: (value: number | null | undefined) => string,
): string {
    if (!rate) {
        return '';
    }

    const parts = [formatValue(rate.value)];

    if (rate.divisor) {
        parts.push(rate.divisor_label ?? '');
    }

    return parts.filter(Boolean).join(' ');
}

/**
 * Explains which properties a resolved ConceptRate applies to — the primary
 * reason a Concept has more than one simultaneous rate is its filters, not
 * time, so this is what a "why this rate" tooltip should lead with.
 */
export function buildRateExplanationLines(
    detail: Pick<PropertyTaxAssessmentDetail, 'concept_rate'>,
    lookups: PropertyTaxModifierLookups,
): string[] {
    const rate = detail.concept_rate;

    if (!rate) {
        return ['Tarifa histórica: se usó el valor de referencia (tarifa por mil) guardado para este predio; no hay una tarifa configurada asociada.'];
    }

    const filters = rate.filters ?? [];

    if (filters.length === 0) {
        return ['Esta tarifa aplica a todos los predios de este concepto (no tiene condiciones adicionales).'];
    }

    return filters.map((f) => `${filterTypeLabels[f.type] ?? f.type}: ${buildFilterDetail(f, lookups)}`);
}

function capDescription(cap: { type: string; label: string; values: number[] }): string {
    if (cap.type === 'prev_amount_percentage' || cap.type === 'prev_amount_percentage_increase') {
        const percentage = cap.values[0] ?? '—';
        return `${cap.label}: el valor no puede superar un ${percentage}% respecto al año anterior.`;
    }
    return `${cap.label}: límite legal aplicado a este cálculo.`;
}

/**
 * Tooltip lines for the applied-caps icon: which caps fired, plus — when the
 * concept's min_value floor overrode the naturally-calculated tax — what
 * that calculated amount would have been.
 */
export function buildCapAndMinValueLines(
    detail: Pick<PropertyTaxAssessmentDetail, 'applied_caps' | 'min_value_applied' | 'pre_floor_net_value' | 'concept_rate'>,
): string[] {
    const lines = (detail.applied_caps ?? []).map(capDescription);

    if (detail.min_value_applied) {
        const minValue = detail.concept_rate?.concept?.min_value;
        const preFloor = detail.pre_floor_net_value;
        lines.push(
            `Valor mínimo aplicado: el valor calculado originalmente era ${formatCurrency(preFloor === null || preFloor === undefined ? null : Number(preFloor))}, `
            + `pero se cobra el mínimo de ${formatCurrency(minValue === null || minValue === undefined ? null : Number(minValue))} configurado para este concepto.`,
        );
    }

    return lines;
}
