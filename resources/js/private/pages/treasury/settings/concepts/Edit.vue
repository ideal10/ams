<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/private/components/forms/FormPage.vue';
import FormSection from '@/private/components/forms/FormSection.vue';
import FormField from '@/private/components/forms/FormField.vue';
import NumberInput from '@/private/components/forms/inputs/NumberInput.vue';
import SelectInput from '@/private/components/forms/inputs/SelectInput.vue';
import BooleanInput from '@/private/components/forms/inputs/BooleanInput.vue';
import { update } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ConceptController';
import { formatFloat } from '@/private/formatting';
import type { PropertyTaxConcept } from '@/private/types/treasury/settings/PropertyTaxConcept';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';
import type { PropertyTaxConceptRateFilter } from '@/private/types/treasury/settings/PropertyTaxConceptRateFilter';
import type { PropertyTaxConceptCap } from '@/private/types/treasury/settings/PropertyTaxConceptCap';

const filterTypeLabels: Record<string, string> = {
    stratum_matches: 'Estrato coincide',
    property_type_matches: 'Tipo de predio',
    economic_destination_matches: 'Destino económico',
    economic_destination_code_matches: 'Código de destino económico',
    appraisal_in_fiscal_unit_range: 'Avalúo en rango de unidad fiscal',
};

const capTypeLabels: Record<string, string> = {
    prev_amount_percentage: '% del monto anterior',
    prev_amount_percentage_increase: '% de incremento sobre monto anterior',
    law44_of_1990: 'Ley 44 de 1990',
    law1995_of_2019: 'Ley 1995 de 2019',
};

const props = defineProps<{
    concept: PropertyTaxConcept & { statute?: PropertyTaxStatute };
    statutes: Pick<PropertyTaxStatute, 'id' | 'name'>[];
    conceptRateFilters: (Pick<PropertyTaxConceptRateFilter, 'id' | 'type' | 'values'>)[];
    conceptCaps: (Pick<PropertyTaxConceptCap, 'id' | 'type' | 'values' | 'priority'>)[];
}>();

const rateTypeOptions = [
    { value: 'property', label: 'Predial' },
    { value: 'fire_department', label: 'Bomberos' },
    { value: 'environmental', label: 'Ambiental' },
    { value: 'street_lighting', label: 'Alumbrado Público' },
];

const currentRate = props.concept.rates?.[0];

const form = useForm({
    type: props.concept.type,
    value: currentRate?.value ?? null as number | null,
    min_value: props.concept.min_value !== null ? Number(props.concept.min_value) : null,
    divisor: currentRate?.divisor ?? null,
    applies_from_year: currentRate?.applies_from_year ?? null as number | null,
    applies_to_year: currentRate?.applies_to_year ?? null,
    applies_from_month: currentRate?.applies_from_month ?? null as number | null,
    applies_to_month: currentRate?.applies_to_month ?? null,
    has_incentive_discount: props.concept.has_incentive_discount,
    has_interest: props.concept.has_interest,
    has_interest_discount: props.concept.has_interest_discount,
    statute_id: props.concept.statute?.id ?? null as number | null,
    filter_ids: (currentRate?.filters ?? []).map((f) => f.id!),
    cap_ids: (props.concept.caps ?? []).map((c) => c.id!),
    parent_concept_id: props.concept.parent?.id ?? null,
});

function toggleFilter(id: number) {
    const idx = form.filter_ids.indexOf(id);
    idx === -1 ? form.filter_ids.push(id) : form.filter_ids.splice(idx, 1);
}

function toggleCap(id: number) {
    const idx = form.cap_ids.indexOf(id);
    idx === -1 ? form.cap_ids.push(id) : form.cap_ids.splice(idx, 1);
}
</script>

<template>
    <FormPage title="Editar Tarifa Predial" :form="form" @submit="form.put(update(concept))">
        <FormSection title="Configuración">
            <FormField id="statute-id" label="Estatuto" :error="form.errors.statute_id" required>
                <SelectInput id="statute-id" v-model="form.statute_id" :options="statutes.map(s => ({ value: s.id!, label: s.name }))"></SelectInput>
            </FormField>
            <FormField id="type" label="Tipo" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="rateTypeOptions"></SelectInput>
            </FormField>
        </FormSection>

        <FormSection title="Valores">
            <FormField id="value" label="Valor" :error="form.errors.value" required>
                <NumberInput id="value" v-model="form.value" :min="0" :step="0.000001"></NumberInput>
            </FormField>
            <FormField id="min-value" label="Valor mínimo" :error="form.errors.min_value">
                <NumberInput id="min-value" v-model="form.min_value" :min="0"></NumberInput>
            </FormField>
            <FormField id="divisor" label="Divisor" :error="form.errors.divisor">
                <NumberInput id="divisor" v-model="form.divisor" :min="0"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection title="Vigencia">
            <FormField id="applies-from-year" label="Año inicial" :error="form.errors.applies_from_year" required>
                <NumberInput id="applies-from-year" v-model="form.applies_from_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-to-year" label="Año final" :error="form.errors.applies_to_year">
                <NumberInput id="applies-to-year" v-model="form.applies_to_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-from-month" label="Mes inicial" :error="form.errors.applies_from_month" required>
                <NumberInput id="applies-from-month" v-model="form.applies_from_month" :min="1" :max="12"></NumberInput>
            </FormField>
            <FormField id="applies-to-month" label="Mes final" :error="form.errors.applies_to_month">
                <NumberInput id="applies-to-month" v-model="form.applies_to_month" :min="1" :max="12"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection title="Opciones">
            <FormField id="has-incentive-discount" label="">
                <BooleanInput id="has-incentive-discount" label="Descuento incentivo" v-model="form.has_incentive_discount"></BooleanInput>
            </FormField>
            <FormField id="has-interest" label="">
                <BooleanInput id="has-interest" label="Aplica interés" v-model="form.has_interest"></BooleanInput>
            </FormField>
            <FormField id="has-interest-discount" label="">
                <BooleanInput id="has-interest-discount" label="Descuento de interés" v-model="form.has_interest_discount"></BooleanInput>
            </FormField>
        </FormSection>

        <FormSection v-if="conceptRateFilters.length > 0" title="Filtros">
            <FormField id="filter-ids" label="Filtros aplicables">
                <div class="d-flex flex-column gap-1">
                    <div v-for="rf in conceptRateFilters" :key="rf.id" class="form-check">
                        <input
                            :id="`filter-${rf.id}`"
                            class="form-check-input"
                            type="checkbox"
                            :value="rf.id"
                            :checked="form.filter_ids.includes(rf.id!)"
                            @change="toggleFilter(rf.id!)"
                        >
                        <label :for="`filter-${rf.id}`" class="form-check-label">
                            <span class="fw-medium">{{ filterTypeLabels[rf.type] ?? rf.type }}</span>
                            <span class="text-muted small ms-1">{{ rf.values?.join(', ') }}</span>
                        </label>
                    </div>
                </div>
            </FormField>
        </FormSection>

        <FormSection v-if="conceptCaps.length > 0" title="Topes">
            <FormField id="cap-ids" label="Topes aplicables">
                <div class="d-flex flex-column gap-1">
                    <div v-for="cap in conceptCaps" :key="cap.id" class="form-check">
                        <input
                            :id="`cap-${cap.id}`"
                            class="form-check-input"
                            type="checkbox"
                            :value="cap.id"
                            :checked="form.cap_ids.includes(cap.id!)"
                            @change="toggleCap(cap.id!)"
                        >
                        <label :for="`cap-${cap.id}`" class="form-check-label">
                            <span class="fw-medium">{{ capTypeLabels[cap.type] ?? cap.type }}</span>
                            <span class="text-muted small ms-1">{{ formatFloat(cap.values?.[0] ?? 0) }}% — Prioridad: {{ cap.priority }}</span>
                        </label>
                    </div>
                </div>
            </FormField>
        </FormSection>
    </FormPage>
</template>
