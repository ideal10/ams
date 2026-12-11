<script setup lang="ts">
import { ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptRateFilterController';
import { PropertyTaxConceptRateFilterType } from '@/office/types/treasury/settings/PropertyTaxConceptRateFilterType';
import conceptRateFiltersRoutes from '@/routes/office/treasury/property_tax_settings/concept_rate_filters';

const props = defineProps<{
    typeLabels: Record<string, string>;
    propertyTypes: { id: number; name: string; code: string }[];
    economicDestinations: { id: number; name: string }[];
    fiscalUnitRanges: { id: number; name: string }[];
}>();

const typeOptions = Object.entries(props.typeLabels).map(([value, label]) => ({ value, label }));

const form = useForm({
    type: null as string | null,
    values: [] as (string | number)[],
});

const stratumText = ref('');

watch(() => form.type, () => {
    form.values = [];
    stratumText.value = '';
});

function toggleValue(val: string | number) {
    const idx = form.values.indexOf(val);
    if (idx === -1) {
        form.values.push(val);
    } else {
        form.values.splice(idx, 1);
    }
}

function isSelected(val: string | number): boolean {
    return form.values.includes(val);
}

function submit() {
    if (form.type === PropertyTaxConceptRateFilterType.STRATUM_MATCHES) {
        form.values = stratumText.value
            .split(',')
            .map((v) => parseInt(v.trim()))
            .filter((n) => !isNaN(n));
    }
    form.post(store());
}
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.concept_rate_filters.create" :create-href="conceptRateFiltersRoutes.create().url" :back-href="conceptRateFiltersRoutes.index().url" :layout="PropertyTax" title="Crear Filtro de Tarifa" :form="form" @submit="submit()">
        <FormSection title="Tipo">
            <FormField id="type" label="Tipo de filtro" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="typeOptions"></SelectInput>
            </FormField>
        </FormSection>

        <FormSection v-if="form.type" title="Valores">
            <!-- stratum_matches -->
            <template v-if="form.type === PropertyTaxConceptRateFilterType.STRATUM_MATCHES">
                <FormField id="strata" label="Estratos (separados por coma)" :error="form.errors.values">
                    <TextInput id="strata" v-model="stratumText" placeholder="Ej: 1, 2, 3"></TextInput>
                </FormField>
                <p class="small text-muted mb-0">Ingresa los números de estrato separados por coma.</p>
            </template>

            <!-- property_type_matches -->
            <template v-else-if="form.type === PropertyTaxConceptRateFilterType.PROPERTY_TYPE_MATCHES">
                <FormField id="property-types" label="Tipos de predio" :error="form.errors.values">
                    <div class="d-flex flex-column gap-1">
                        <div v-for="pt in propertyTypes" :key="pt.id" class="form-check">
                            <input
                                :id="`pt-${pt.id}`"
                                class="form-check-input"
                                type="checkbox"
                                :value="pt.id"
                                :checked="isSelected(pt.id)"
                                @change="toggleValue(pt.id)"
                            >
                            <label :for="`pt-${pt.id}`" class="form-check-label">
                                {{ pt.name }} <span class="text-muted small">({{ pt.code }})</span>
                            </label>
                        </div>
                    </div>
                </FormField>
            </template>

            <!-- economic_destination_matches -->
            <template v-else-if="form.type === PropertyTaxConceptRateFilterType.ECONOMIC_DESTINATION_MATCHES">
                <FormField id="eco-destinations" label="Destinos económicos" :error="form.errors.values">
                    <div class="d-flex flex-column gap-1">
                        <div v-for="dest in economicDestinations" :key="dest.id" class="form-check">
                            <input
                                :id="`dest-${dest.id}`"
                                class="form-check-input"
                                type="checkbox"
                                :value="dest.id"
                                :checked="isSelected(dest.id)"
                                @change="toggleValue(dest.id)"
                            >
                            <label :for="`dest-${dest.id}`" class="form-check-label">{{ dest.name }}</label>
                        </div>
                    </div>
                </FormField>
            </template>

            <!-- economic_destination_code_matches -->
            <template v-else-if="form.type === PropertyTaxConceptRateFilterType.ECONOMIC_DESTINATION_CODE_MATCHES">
                <FormField id="eco-codes" label="Códigos de destino económico" :error="form.errors.values">
                    <div class="d-flex flex-column gap-1">
                        <div class="form-check">
                            <input id="code-r" class="form-check-input" type="checkbox" value="R" :checked="isSelected('R')" @change="toggleValue('R')">
                            <label for="code-r" class="form-check-label">R — Residencial</label>
                        </div>
                        <div class="form-check">
                            <input id="code-s" class="form-check-input" type="checkbox" value="S" :checked="isSelected('S')" @change="toggleValue('S')">
                            <label for="code-s" class="form-check-label">S — Vivienda de Interés Social</label>
                        </div>
                    </div>
                </FormField>
            </template>

            <!-- appraisal_in_fiscal_unit_range -->
            <template v-else-if="form.type === PropertyTaxConceptRateFilterType.APPRAISAL_IN_FISCAL_UNIT_RANGE">
                <FormField id="fiscal-ranges" label="Rangos de unidad fiscal" :error="form.errors.values">
                    <div class="d-flex flex-column gap-1">
                        <div v-for="range in fiscalUnitRanges" :key="range.id" class="form-check">
                            <input
                                :id="`range-${range.id}`"
                                class="form-check-input"
                                type="checkbox"
                                :value="range.id"
                                :checked="isSelected(range.id)"
                                @change="toggleValue(range.id)"
                            >
                            <label :for="`range-${range.id}`" class="form-check-label">{{ range.name }}</label>
                        </div>
                    </div>
                </FormField>
            </template>
        </FormSection>
    </FormPage>
</template>
