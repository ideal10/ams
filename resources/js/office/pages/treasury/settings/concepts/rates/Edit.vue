<script setup lang="ts">
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import NumberInput from '@/office/components/forms/inputs/NumberInput.vue';
import { update } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptRateController';
import { filterTypeLabels, buildFilterDetail } from '@/office/formatting/propertyTaxModifiers';
import type { PropertyTaxConcept } from '@/office/types/treasury/settings/PropertyTaxConcept';
import type { PropertyTaxConceptRate } from '@/office/types/treasury/settings/PropertyTaxConceptRate';
import type { PropertyTaxConceptRateFilter } from '@/office/types/treasury/settings/PropertyTaxConceptRateFilter';
import conceptRatesRoutes from '@/routes/office/treasury/property_tax_settings/concepts/rates';
import conceptsRoutes from '@/routes/office/treasury/property_tax_settings/concepts';

const props = defineProps<{
    concept: PropertyTaxConcept;
    rate: PropertyTaxConceptRate & { filters?: PropertyTaxConceptRateFilter[] };
    conceptRateFilters: (Pick<PropertyTaxConceptRateFilter, 'id' | 'type' | 'values'>)[];
    propertyTypes: { id: number; name: string; code: string }[];
    economicDestinations: { id: number; name: string }[];
    fiscalUnitRanges: { id: number; name: string }[];
}>();

const form = useForm({
    value: props.rate.value as number | null,
    divisor: props.rate.divisor as number | null,
    applies_from_year: props.rate.applies_from_year as number | null,
    applies_to_year: props.rate.applies_to_year as number | null,
    applies_from_month: props.rate.applies_from_month as number | null,
    applies_to_month: props.rate.applies_to_month as number | null,
    filter_ids: (props.rate.filters ?? []).map((f) => f.id!),
});

function toggleFilter(id: number) {
    const idx = form.filter_ids.indexOf(id);
    idx === -1 ? form.filter_ids.push(id) : form.filter_ids.splice(idx, 1);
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
    <FormPage create-route="office.treasury.property_tax_settings.concepts.rates.create" :create-href="conceptRatesRoutes.create(concept.id!).url" :back-href="conceptsRoutes.edit(concept.id!).url" :layout="PropertyTax" :title="`Editar Tarifa — ${concept.type_label}`" :form="form" @submit="form.put(update(rate))">
        <FormSection title="Valores">
            <FormField id="value" label="Valor" :error="form.errors.value" required>
                <NumberInput id="value" v-model="form.value" :min="0" :step="0.000001"></NumberInput>
            </FormField>
            <FormField id="divisor" label="Divisor" :error="form.errors.divisor">
                <NumberInput id="divisor" v-model="form.divisor" :min="0"></NumberInput>
            </FormField>
        </FormSection>

        <FormSection v-if="conceptRateFilters.length > 0" title="Filtros">
            <p class="text-muted small">
                Elige a qué predios aplica esta tarifa. Es la forma principal de tener
                varias tarifas para el mismo concepto — por ejemplo, una tarifa para
                predios residenciales y otra para comerciales, ambas vigentes al
                mismo tiempo.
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
