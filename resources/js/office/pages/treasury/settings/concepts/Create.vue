<script setup lang="ts">
import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import NumberInput from '@/office/components/forms/inputs/NumberInput.vue';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import BooleanInput from '@/office/components/forms/inputs/BooleanInput.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptController';
import { filterTypeLabels, capTypeLabels, rateSettingTypeLabels, buildFilterDetail, buildCapDetail } from '@/office/formatting/propertyTaxModifiers';
import type { PropertyTaxStatute } from '@/office/types/treasury/settings/PropertyTaxStatute';
import type { PropertyTaxConceptRateFilter } from '@/office/types/treasury/settings/PropertyTaxConceptRateFilter';
import type { PropertyTaxConceptCap } from '@/office/types/treasury/settings/PropertyTaxConceptCap';
import conceptsRoutes from '@/routes/office/treasury/property_tax_settings/concepts';

const props = defineProps<{
    statutes: Pick<PropertyTaxStatute, 'id' | 'name'>[];
    concepts: { id: number; type: string; statute_id: number }[];
    conceptRateFilters: (Pick<PropertyTaxConceptRateFilter, 'id' | 'type' | 'values'>)[];
    conceptCaps: (Pick<PropertyTaxConceptCap, 'id' | 'type' | 'values' | 'priority'>)[];
    propertyTypes: { id: number; name: string; code: string }[];
    economicDestinations: { id: number; name: string }[];
    fiscalUnitRanges: { id: number; name: string }[];
    preselectedStatuteId?: number | null;
}>();

const rateTypeOptions = [
    { value: 'property', label: rateSettingTypeLabels.property },
    { value: 'fire_department', label: rateSettingTypeLabels.fire_department },
    { value: 'environmental', label: rateSettingTypeLabels.environmental },
    { value: 'street_lighting', label: rateSettingTypeLabels.street_lighting },
];

const form = useForm({
    type: null as string | null,
    value: null as number | null,
    min_value: null as number | null,
    divisor: 100 as number | null,
    applies_from_year: null as number | null,
    applies_to_year: null as number | null,
    applies_from_month: null as number | null,
    applies_to_month: null as number | null,
    has_incentive_discount: false,
    has_interest: true,
    has_interest_discount: true,
    statute_id: props.preselectedStatuteId ?? null as number | null,
    filter_ids: [] as number[],
    cap_ids: [] as number[],
    parent_concept_id: null as number | null,
    parent_concept_type: null as string | null,
});

// Only concepts in the same statute can realistically resolve as a parent —
// the calculator only considers concepts loaded for the current statute.
const parentConceptOptions = computed(() => props.concepts
    .filter((c) => c.statute_id === form.statute_id)
    .map((c) => ({ value: c.id, label: `${rateSettingTypeLabels[c.type] ?? c.type} (#${c.id})` })));

function toggleFilter(id: number) {
    const idx = form.filter_ids.indexOf(id);
    idx === -1 ? form.filter_ids.push(id) : form.filter_ids.splice(idx, 1);
}

function toggleCap(id: number) {
    const idx = form.cap_ids.indexOf(id);
    idx === -1 ? form.cap_ids.push(id) : form.cap_ids.splice(idx, 1);
}

function filterDetail(rf: PropertyTaxConceptRateFilter): string {
    return buildFilterDetail(rf, {
        propertyTypes: props.propertyTypes,
        economicDestinations: props.economicDestinations,
        fiscalUnitRanges: props.fiscalUnitRanges,
    });
}
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.concepts.create" :create-href="conceptsRoutes.create().url" :back-href="conceptsRoutes.index().url" :layout="PropertyTax" title="Crear Tarifa Predial" :form="form" @submit="form.post(store())">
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

        <FormSection title="Concepto padre (opcional)">
            <p class="text-muted small">
                Úsalo cuando este concepto es un recargo calculado sobre el
                resultado de otro (por ejemplo, bomberil o ambiental sobre el
                predial). Si eliges un concepto específico, tiene prioridad
                sobre el tipo; el tipo es principalmente para datos migrados
                donde no se enlazó un concepto concreto.
            </p>
            <FormField id="parent-concept-id" label="Concepto padre" :error="form.errors.parent_concept_id">
                <SelectInput id="parent-concept-id" v-model="form.parent_concept_id" :options="parentConceptOptions" placeholder="— Ninguno —"></SelectInput>
            </FormField>
            <FormField id="parent-concept-type" label="Tipo de concepto padre" :error="form.errors.parent_concept_type">
                <SelectInput id="parent-concept-type" v-model="form.parent_concept_type" :options="rateTypeOptions" placeholder="— Ninguno —"></SelectInput>
            </FormField>
        </FormSection>

        <FormSection v-if="conceptRateFilters.length > 0" title="Filtros">
            <p class="text-muted small">
                Elige a qué predios aplica esta tarifa inicial. Si luego necesitas
                una tarifa distinta para otro segmento de predios (por ejemplo,
                comercial en vez de residencial), agrégala como una tarifa adicional
                desde la edición del concepto — ambas aplicarán al mismo tiempo.
            </p>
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
                            <span class="text-muted small ms-1">{{ filterDetail(rf) }}</span>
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
                            <span class="text-muted small ms-1">{{ buildCapDetail(cap) }} — Prioridad: {{ cap.priority }}</span>
                        </label>
                    </div>
                </div>
            </FormField>
        </FormSection>

        <FormSection title="Vigencia (opcional)">
            <p class="text-muted small">
                Deja estos campos vacíos para que la tarifa aplique en cualquier
                momento. Solo úsalos en el caso excepcional de que el valor deba
                cambiar a mitad de un período fiscal.
            </p>
            <FormField id="applies-from-year" label="Año inicial" :error="form.errors.applies_from_year">
                <NumberInput id="applies-from-year" v-model="form.applies_from_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-to-year" label="Año final" :error="form.errors.applies_to_year">
                <NumberInput id="applies-to-year" v-model="form.applies_to_year" :min="2000" :max="2100"></NumberInput>
            </FormField>
            <FormField id="applies-from-month" label="Mes inicial" :error="form.errors.applies_from_month">
                <NumberInput id="applies-from-month" v-model="form.applies_from_month" :min="1" :max="12"></NumberInput>
            </FormField>
            <FormField id="applies-to-month" label="Mes final" :error="form.errors.applies_to_month">
                <NumberInput id="applies-to-month" v-model="form.applies_to_month" :min="1" :max="12"></NumberInput>
            </FormField>
        </FormSection>
    </FormPage>
</template>
