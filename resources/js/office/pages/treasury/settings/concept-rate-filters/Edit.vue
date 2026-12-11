<script setup lang="ts">
import { ref, reactive, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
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
    form.put(update(props.conceptRateFilter));
}

// Debug panel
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

        <!-- Debug panel (outside form submission) -->
        <div class="card mt-2">
            <div
                class="card-header card-header-toggle d-flex justify-content-between align-items-center"
                @click="debugVisible = !debugVisible"
            >
                <span class="fw-semibold small">Probar filtro</span>
                <span class="text-muted small">{{ debugVisible ? '▲ Ocultar' : '▼ Mostrar' }}</span>
            </div>
            <div v-show="debugVisible" class="card-body">
                <p class="text-muted small mb-3">
                    Ingresa los atributos de un predio para comprobar si este filtro (en su estado <em>guardado</em>) coincidiría con él.
                </p>
                <div class="row g-2 mb-3">
                    <template v-if="conceptRateFilter.type === PropertyTaxConceptRateFilterType.STRATUM_MATCHES">
                        <div class="col-md-3">
                            <label class="form-label small mb-1">Estrato del predio</label>
                            <input v-model.number="debugInput.stratum" type="number" class="form-control form-control-sm" :min="1" :max="6">
                        </div>
                    </template>
                    <template v-else-if="conceptRateFilter.type === PropertyTaxConceptRateFilterType.PROPERTY_TYPE_MATCHES">
                        <div class="col-md-4">
                            <label class="form-label small mb-1">Tipo de predio</label>
                            <select v-model.number="debugInput.property_type_id" class="form-select form-select-sm">
                                <option :value="null">— Seleccionar —</option>
                                <option v-for="pt in propertyTypes" :key="pt.id" :value="pt.id">{{ pt.name }} ({{ pt.code }})</option>
                            </select>
                        </div>
                    </template>
                    <template v-else-if="conceptRateFilter.type === PropertyTaxConceptRateFilterType.ECONOMIC_DESTINATION_MATCHES">
                        <div class="col-md-5">
                            <label class="form-label small mb-1">Destino económico</label>
                            <select v-model.number="debugInput.economic_destination_id" class="form-select form-select-sm">
                                <option :value="null">— Seleccionar —</option>
                                <option v-for="dest in economicDestinations" :key="dest.id" :value="dest.id">{{ dest.name }}</option>
                            </select>
                        </div>
                    </template>
                    <template v-else-if="conceptRateFilter.type === PropertyTaxConceptRateFilterType.ECONOMIC_DESTINATION_CODE_MATCHES">
                        <div class="col-md-3">
                            <label class="form-label small mb-1">Código destino</label>
                            <select v-model="debugInput.economic_destination_code" class="form-select form-select-sm">
                                <option value="">— Seleccionar —</option>
                                <option value="R">R — Residencial</option>
                                <option value="S">S — VIS</option>
                            </select>
                        </div>
                    </template>
                    <template v-else-if="conceptRateFilter.type === PropertyTaxConceptRateFilterType.APPRAISAL_IN_FISCAL_UNIT_RANGE">
                        <div class="col-md-4">
                            <label class="form-label small mb-1">Avalúo catastral</label>
                            <input v-model.number="debugInput.appraisal_value" type="number" class="form-control form-control-sm" :min="0" step="1000">
                        </div>
                    </template>
                </div>

                <button
                    type="button"
                    class="btn btn-sm btn-outline-secondary"
                    :disabled="debugLoading"
                    @click="runDebug"
                >
                    {{ debugLoading ? 'Verificando…' : 'Probar filtro' }}
                </button>

                <div v-if="debugResult !== null" class="mt-3">
                    <span v-if="debugResult.matched" class="badge bg-success fs-6 px-3 py-2">✓ Coincide</span>
                    <span v-else class="badge bg-danger fs-6 px-3 py-2">✗ No coincide</span>
                </div>
            </div>
        </div>
    </FormPage>
</template>
