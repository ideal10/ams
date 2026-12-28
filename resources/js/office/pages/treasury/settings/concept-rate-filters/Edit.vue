<script setup lang="ts">
import { ref, reactive, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { UiBadge, UiButton, UiCheckbox, UiFormGrid, UiPanel, UiSelect } from '@ideal10/stylebook';
import FormPage from '@/office/components/forms/FormPage.vue';
import PropertyTax from '@/office/layouts/PropertyTax.vue';
import FormSection from '@/office/components/forms/FormSection.vue';
import FormField from '@/office/components/forms/FormField.vue';
import SelectInput from '@/office/components/forms/inputs/SelectInput.vue';
import TextInput from '@/office/components/forms/inputs/TextInput.vue';
import { update, debug as debugFilter } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptRateFilterController';
import { PropertyTaxConceptRateFilterType } from '@/office/types/treasury/settings/PropertyTaxConceptRateFilterType';
import type { PropertyTaxConceptRateFilter } from '@/office/types/treasury/settings/PropertyTaxConceptRateFilter';
import conceptRateFiltersRoutes from '@/routes/office/treasury/property_tax_settings/concept_rate_filters';

const props = defineProps<{
    conceptRateFilter: PropertyTaxConceptRateFilter;
    typeLabels: Record<string, string>;
    propertyTypes: { id: number; name: string; code: string }[];
    economicDestinations: { id: number; name: string }[];
    fiscalUnitRanges: { id: number; name: string }[];
}>();

const typeOptions = Object.entries(props.typeLabels).map(([value, label]) => ({ value, label }));

const initialStratum = props.conceptRateFilter.type === PropertyTaxConceptRateFilterType.STRATUM_MATCHES
    ? (props.conceptRateFilter.values as number[]).join(', ')
    : '';

const stratumText = ref(initialStratum);

const form = useForm({
    type: props.conceptRateFilter.type as string,
    values: [...props.conceptRateFilter.values] as (string | number)[],
});

watch(() => form.type, (newType, oldType) => {
    if (newType !== oldType) {
        form.values = [];
        stratumText.value = '';
    }
});

function submit() {
    if (form.type === PropertyTaxConceptRateFilterType.STRATUM_MATCHES) {
        form.values = stratumText.value
            .split(',')
            .map((v) => parseInt(v.trim()))
            .filter((n) => !isNaN(n));
    }
    form.put(update(props.conceptRateFilter).url);
}

// Debug panel
const destinationCodeOptions = [
    { value: '', label: '— Seleccionar —' },
    { value: 'R', label: 'R — Residencial' },
    { value: 'S', label: 'S — VIS' },
];

const debugVisible = ref(false);
const debugLoading = ref(false);
const debugResult = ref<{ matched: boolean } | null>(null);
const debugInput = reactive({
    stratum: null as number | null,
    property_type_id: null as number | null,
    economic_destination_id: null as number | null,
    economic_destination_code: '' as string,
    appraisal_value: null as number | null,
});

async function runDebug() {
    debugLoading.value = true;
    debugResult.value = null;
    try {
        const csrfToken = (document.querySelector('meta[name="csrf-token"]') as HTMLMetaElement | null)?.content ?? '';
        const response = await fetch(debugFilter.url(props.conceptRateFilter), {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrfToken,
                Accept: 'application/json',
            },
            body: JSON.stringify(debugInput),
        });
        debugResult.value = await response.json() as { matched: boolean };
    } finally {
        debugLoading.value = false;
    }
}
</script>

<template>
    <FormPage create-route="office.treasury.property_tax_settings.concept_rate_filters.create" :create-href="conceptRateFiltersRoutes.create().url" :back-href="conceptRateFiltersRoutes.index().url" :layout="PropertyTax" title="Editar Filtro de Tarifa" :form="form" @submit="submit()">
        <FormSection title="Tipo">
            <FormField id="type" label="Tipo de filtro" :error="form.errors.type" required>
                <SelectInput id="type" v-model="form.type" :options="typeOptions"></SelectInput>
            </FormField>
        </FormSection>

        <FormSection v-if="form.type" title="Valores">
            <!-- stratum_matches -->
            <template v-if="form.type === PropertyTaxConceptRateFilterType.STRATUM_MATCHES">
                <FormField id="strata" label="Estratos (separados por coma)" :error="form.errors.values" hint="Ingresa los números de estrato separados por coma.">
                    <TextInput id="strata" v-model="stratumText" placeholder="Ej: 1, 2, 3"></TextInput>
                </FormField>
            </template>

            <!-- property_type_matches -->
            <template v-else-if="form.type === PropertyTaxConceptRateFilterType.PROPERTY_TYPE_MATCHES">
                                <FormField id="property-types" label="Tipos de predio" :error="form.errors.values" :span="3">
                    <div class="flex flex-col gap-1">
                        <UiCheckbox v-for="pt in propertyTypes" :key="pt.id" v-model="form.values" :value="pt.id" :label="`${pt.name} (${pt.code})`"></UiCheckbox>
                    </div>
                </FormField>
            </template>

            <!-- economic_destination_matches -->
            <template v-else-if="form.type === PropertyTaxConceptRateFilterType.ECONOMIC_DESTINATION_MATCHES">
                                <FormField id="eco-destinations" label="Destinos económicos" :error="form.errors.values" :span="3">
                    <div class="flex flex-col gap-1">
                        <UiCheckbox v-for="dest in economicDestinations" :key="dest.id" v-model="form.values" :value="dest.id" :label="dest.name"></UiCheckbox>
                    </div>
                </FormField>
            </template>

            <!-- economic_destination_code_matches -->
            <template v-else-if="form.type === PropertyTaxConceptRateFilterType.ECONOMIC_DESTINATION_CODE_MATCHES">
                                <FormField id="eco-codes" label="Códigos de destino económico" :error="form.errors.values" :span="3">
                    <div class="flex flex-col gap-1">
                        <UiCheckbox v-model="form.values" value="R" label="R — Residencial"></UiCheckbox>
                        <UiCheckbox v-model="form.values" value="S" label="S — Vivienda de Interés Social"></UiCheckbox>
                    </div>
                </FormField>
            </template>

            <!-- appraisal_in_fiscal_unit_range -->
            <template v-else-if="form.type === PropertyTaxConceptRateFilterType.APPRAISAL_IN_FISCAL_UNIT_RANGE">
                                <FormField id="fiscal-ranges" label="Rangos de unidad fiscal" :error="form.errors.values" :span="3">
                    <div class="flex flex-col gap-1">
                        <UiCheckbox v-for="range in fiscalUnitRanges" :key="range.id" v-model="form.values" :value="range.id" :label="range.name"></UiCheckbox>
                    </div>
                </FormField>
            </template>
        </FormSection>

        <!-- Debug panel (outside form submission) -->
        <UiPanel title="Probar filtro">
            <template #actions>
                <UiButton variant="link" size="sm" :label="debugVisible ? '▲ Ocultar' : '▼ Mostrar'" @click="debugVisible = !debugVisible"></UiButton>
            </template>

            <div v-show="debugVisible" class="flex flex-col gap-3">
                <p class="text-note text-muted">
                    Ingresa los atributos de un predio para comprobar si este filtro (en su estado <em>guardado</em>) coincidiría con él.
                </p>

                <UiFormGrid :columns="3">
                    <FormField v-if="conceptRateFilter.type === PropertyTaxConceptRateFilterType.STRATUM_MATCHES" id="debug-stratum" label="Estrato del predio">
                        <NumberInput id="debug-stratum" v-model="debugInput.stratum" :min="1" :max="6"></NumberInput>
                    </FormField>
                    <FormField v-else-if="conceptRateFilter.type === PropertyTaxConceptRateFilterType.PROPERTY_TYPE_MATCHES" id="debug-property-type" label="Tipo de predio">
                        <SelectInput
                            id="debug-property-type"
                            :model-value="debugInput.property_type_id"
                            :options="propertyTypes.map((pt) => ({ value: pt.id, label: `${pt.name} (${pt.code})` }))"
                            @update:model-value="debugInput.property_type_id = $event === null ? null : Number($event)"
                        ></SelectInput>
                    </FormField>
                    <FormField v-else-if="conceptRateFilter.type === PropertyTaxConceptRateFilterType.ECONOMIC_DESTINATION_MATCHES" id="debug-destination" label="Destino económico">
                        <SelectInput
                            id="debug-destination"
                            :model-value="debugInput.economic_destination_id"
                            :options="economicDestinations.map((dest) => ({ value: dest.id, label: dest.name }))"
                            @update:model-value="debugInput.economic_destination_id = $event === null ? null : Number($event)"
                        ></SelectInput>
                    </FormField>
                    <UiSelect
                        v-else-if="conceptRateFilter.type === PropertyTaxConceptRateFilterType.ECONOMIC_DESTINATION_CODE_MATCHES"
                        id="debug-destination-code"
                        v-model="debugInput.economic_destination_code"
                        label="Código destino"
                        :options="destinationCodeOptions"
                    ></UiSelect>
                    <FormField v-else-if="conceptRateFilter.type === PropertyTaxConceptRateFilterType.APPRAISAL_IN_FISCAL_UNIT_RANGE" id="debug-appraisal" label="Avalúo catastral">
                        <NumberInput id="debug-appraisal" v-model="debugInput.appraisal_value" :min="0" :step="1000"></NumberInput>
                    </FormField>
                </UiFormGrid>

                <div>
                    <UiButton size="sm" :disabled="debugLoading" :label="debugLoading ? 'Verificando…' : 'Probar filtro'" @click="runDebug"></UiButton>
                </div>

                <div v-if="debugResult !== null">
                    <UiBadge v-if="debugResult.matched" tone="success" solid label="✓ Coincide"></UiBadge>
                    <UiBadge v-else tone="danger" solid label="✗ No coincide"></UiBadge>
                </div>
            </div>
        </UiPanel>
    </FormPage>
</template>
