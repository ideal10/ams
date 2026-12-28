<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { ref, reactive, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { UiBadge, UiButton, UiFormGrid, UiInput, UiPanel, UiSelect, UiStatusToggle, UiTable, UiTooltip } from '@ideal10/stylebook';
import type { UiColumn } from '@ideal10/stylebook';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import { edit as editStatute, debug as debugStatute } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/StatuteController';
import { create as createConcept, edit as editConcept, destroy as destroyConcept, activeToggle as conceptActiveToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptController';
import { formatMonth, formatFloat, formatCurrency } from '@/office/formatting';
import {
    filterTypeShortLabels,
    capTypeLabels,
    capTypeShortLabels,
    rateSettingTypeLabels,
    buildCapDetail,
} from '@/office/formatting/propertyTaxModifiers';
import type { PropertyTaxStatute } from '@/office/types/treasury/settings/PropertyTaxStatute';
import type { PropertyTaxConcept } from '@/office/types/treasury/settings/PropertyTaxConcept';
import type { PropertyTaxConceptRate } from '@/office/types/treasury/settings/PropertyTaxConceptRate';
import type { PropertyTaxConceptRateFilter } from '@/office/types/treasury/settings/PropertyTaxConceptRateFilter';
import type { PropertyTaxConceptCap } from '@/office/types/treasury/settings/PropertyTaxConceptCap';
import statutesRoutes from '@/routes/office/treasury/property_tax_settings/statutes';

type ConceptWithModifiers = PropertyTaxConcept & {
    caps: PropertyTaxConceptCap[];
    rates: (PropertyTaxConceptRate & { filters: PropertyTaxConceptRateFilter[] })[];
};

type StatuteWithConcepts = PropertyTaxStatute & {
    concepts: ConceptWithModifiers[];
};

type DebugFilterResult = { id: number; type: string; values: (string | number)[]; matched: boolean };
type DebugRateResult = {
    id: number;
    type: string;
    value: number;
    divisor: number | null;
    effective_rate: number;
    filters: DebugFilterResult[];
    caps: { id: number; type: string; values: number[]; priority: number }[];
    all_filters_match: boolean;
    would_apply: boolean;
    base_tax: number;
};
type DebugResult = { year: number; appraisal: number; rates: DebugRateResult[] };

const props = defineProps<{
    statute: StatuteWithConcepts;
    propertyTypes: { id: number; name: string; code: string }[];
    economicDestinations: { id: number; name: string }[];
    fiscalUnitRanges: { id: number; name: string }[];
}>();

// Concepts sorted by type (property, fire_department, environmental,
// street_lighting), then by id — no more per-type tabs, this is a flat
// directory of the statute's concepts.
const conceptTypeOrder = ['property', 'fire_department', 'environmental', 'street_lighting'];

const sortedConcepts = computed(() => {
    return props.statute.concepts.slice().sort((a, b) => {
        const typeDiff = conceptTypeOrder.indexOf(a.type) - conceptTypeOrder.indexOf(b.type);
        return typeDiff !== 0 ? typeDiff : (a.id ?? 0) - (b.id ?? 0);
    });
});

const conceptColumns: UiColumn[] = [
    { key: 'type_label', label: 'Tipo' },
    { key: 'min_value', label: 'Valor mínimo', align: 'right' },
    { key: 'parent', label: 'Concepto padre' },
    { key: 'rates', label: 'Tarifas', align: 'center' },
    { key: 'caps', label: 'Topes' },
    { key: 'options', label: 'Opciones', align: 'center' },
    { key: 'is_active', label: 'Estado' },
    { key: 'actions', label: 'Acciones' },
];

const destinationCodeOptions = [
    { value: '', label: '— Ninguno —' },
    { value: 'R', label: 'R — Residencial' },
    { value: 'S', label: 'S — VIS' },
];

const propertyTypeOptions = computed(() => [
    { value: null, label: '— Ninguno —' },
    ...props.propertyTypes.map((pt) => ({ value: pt.id, label: `${pt.name} (${pt.code})` })),
]);

const economicDestinationOptions = computed(() => [
    { value: null, label: '— Ninguno —' },
    ...props.economicDestinations.map((dest) => ({ value: dest.id, label: dest.name })),
]);

// Debug panel state
const debugVisible = ref(false);
const debugLoading = ref(false);
const debugResult = ref<DebugResult | null>(null);
const debugForm = reactive({
    year: new Date().getFullYear(),
    stratum: null as number | null,
    property_type_id: null as number | null,
    economic_destination_id: null as number | null,
    economic_destination_code: '' as string,
    appraisal: null as number | null,
});

async function runDebug() {
    debugLoading.value = true;
    debugResult.value = null;
    try {
        const params = new URLSearchParams();
        params.set('year', String(debugForm.year));
        if (debugForm.stratum !== null && (debugForm.stratum as unknown) !== '') { params.set('stratum', String(debugForm.stratum)); }
        if (debugForm.property_type_id !== null && (debugForm.property_type_id as unknown) !== '') { params.set('property_type_id', String(debugForm.property_type_id)); }
        if (debugForm.economic_destination_id !== null && (debugForm.economic_destination_id as unknown) !== '') { params.set('economic_destination_id', String(debugForm.economic_destination_id)); }
        if (debugForm.economic_destination_code) { params.set('economic_destination_code', debugForm.economic_destination_code); }
        if (debugForm.appraisal !== null && (debugForm.appraisal as unknown) !== '') { params.set('appraisal', String(debugForm.appraisal)); }

        const response = await fetch(debugStatute.url(props.statute) + '?' + params.toString(), {
            headers: { Accept: 'application/json' },
        });
        debugResult.value = await response.json() as DebugResult;
    } finally {
        debugLoading.value = false;
    }
}

const { can } = usePermissions();
</script>

<template>
    <Layout :title="statute.name">
        <template #actions>
            <ActionButtons create-route="office.treasury.property_tax_settings.statutes.create" :create-href="statutesRoutes.create().url" :search-href="statutesRoutes.index().url"></ActionButtons>
        </template>

        <!-- Statute summary -->
        <UiPanel title="Detalles del Estatuto">
            <template #actions>
                <UiButton v-if="can('treasury.statutes.manage')" size="sm" label="Editar" @click="router.get(editStatute(statute))"></UiButton>
            </template>
            <div class="flex flex-wrap items-center gap-x-6 gap-y-1 text-note">
                <div>
                    <span class="text-muted">Vigencia:</span>
                    {{ statute.applies_from_year ?? '—' }}
                    <template v-if="statute.applies_from_month"> / {{ formatMonth(statute.applies_from_month) }}</template>
                    —
                    {{ statute.applies_to_year ?? '∞' }}
                    <template v-if="statute.applies_to_month"> / {{ formatMonth(statute.applies_to_month) }}</template>
                </div>
                <div>
                    <span class="text-muted">Inicio interés:</span>
                    {{ statute.interest_start_year ?? '—' }}
                    <template v-if="statute.interest_start_month"> / {{ formatMonth(statute.interest_start_month) }}</template>
                </div>
                <div class="flex items-center gap-1">
                    <span class="text-muted">Desc. incentivo en deuda:</span>
                    <UiBadge :tone="statute.has_incentive_discount_on_debt ? 'success' : 'danger'" :label="statute.has_incentive_discount_on_debt ? 'Sí' : 'No'"></UiBadge>
                </div>
                <div v-if="statute.administrative_charge">
                    <span class="text-muted">Cargo adm.:</span>
                    {{ formatFloat(statute.administrative_charge) }}
                </div>
                <UiBadge :tone="statute.is_active ? 'success' : 'neutral'" :label="statute.is_active ? 'Activo' : 'Inactivo'"></UiBadge>
            </div>
        </UiPanel>

        <!-- Concepts section -->
        <UiPanel :title="`Conceptos (${statute.concepts.length})`" flush>
            <template #actions>
                <UiButton
                    v-if="can('treasury.concepts.manage')"
                    variant="primary"
                    size="sm"
                    icon="add"
                    label="Agregar concepto"
                    @click="router.get(createConcept({ query: { statute_id: statute.id } }))"
                ></UiButton>
            </template>

            <UiTable
                v-if="sortedConcepts.length > 0"
                :columns="conceptColumns"
                :rows="sortedConcepts"
                empty="Sin conceptos."
            >
                <template #cell-type_label="{ row }">
                    <span class="font-medium">{{ row.type_label }}</span>
                </template>
                <template #cell-min_value="{ row }">
                    {{ row.min_value !== null ? formatCurrency(Number(row.min_value)) : '—' }}
                </template>
                <template #cell-parent="{ row }">{{ row.parent?.type_label ?? '—' }}</template>
                <template #cell-rates="{ row }">
                    <UiBadge tone="neutral" :label="row.rates?.length ?? 0"></UiBadge>
                </template>
                <template #cell-caps="{ row }">
                    <span class="inline-flex flex-wrap gap-1">
                        <UiTooltip
                            v-for="c in row.caps"
                            :key="c.id"
                            :text="`${capTypeLabels[c.type] ?? c.type}: ${buildCapDetail(c)}`"
                        >
                            <UiBadge tone="warning" :label="capTypeShortLabels[c.type] ?? c.type"></UiBadge>
                        </UiTooltip>
                    </span>
                    <span v-if="!row.caps?.length" class="text-muted">—</span>
                </template>
                <template #cell-options="{ row }">
                    <span class="inline-flex flex-wrap justify-center gap-1">
                        <UiBadge v-if="row.has_interest" tone="neutral" label="Interés"></UiBadge>
                        <UiBadge v-if="row.has_interest_discount" tone="neutral" label="Desc. interés"></UiBadge>
                        <UiBadge v-if="row.has_incentive_discount" tone="neutral" label="Desc. incentivo"></UiBadge>
                    </span>
                </template>
                <template #cell-is_active="{ row }">
                    <UiStatusToggle
                        v-model="row.is_active"
                        :disabled="!can('treasury.concepts.manage')"
                        @update:model-value="router.patch(conceptActiveToggle(row))"
                    ></UiStatusToggle>
                </template>
                <template #cell-actions="{ row }">
                    <span class="inline-flex items-center gap-1 whitespace-nowrap">
                        <UiButton v-if="can('treasury.concepts.manage')" size="sm" label="Editar" @click="router.get(editConcept(row))"></UiButton>
                        <ConfirmAction
                            permission="treasury.concepts.manage"
                            label="Eliminar"
                            message="¿Eliminar este concepto?"
                            @confirm="router.delete(destroyConcept(row))"
                        ></ConfirmAction>
                    </span>
                </template>
            </UiTable>
            <p v-else class="p-3 text-note text-muted">Este estatuto no tiene conceptos. Agrega uno para configurar el cálculo del impuesto.</p>
        </UiPanel>

        <!-- Debug panel -->
        <UiPanel title="Probar tarifas">
            <template #actions>
                <UiButton size="sm" variant="link" :label="debugVisible ? '▲ Ocultar' : '▼ Mostrar'" @click="debugVisible = !debugVisible"></UiButton>
            </template>
            <div v-show="debugVisible" class="flex flex-col gap-3">
                <p class="text-note text-muted">
                    Ingresa los atributos de un predio para ver cuáles tarifas de este estatuto aplicarían y cuál sería el impuesto base estimado.
                </p>
                <UiFormGrid :columns="3">
                    <UiInput v-model="debugForm.year" label="Año" type="number" :min="2000" :max="2100"></UiInput>
                    <UiInput v-model="debugForm.stratum" label="Estrato" type="number" :min="1" :max="6"></UiInput>
                    <UiSelect v-model="debugForm.property_type_id" label="Tipo de predio" :options="propertyTypeOptions"></UiSelect>
                    <UiSelect v-model="debugForm.economic_destination_id" label="Destino económico" :options="economicDestinationOptions"></UiSelect>
                    <UiSelect v-model="debugForm.economic_destination_code" label="Código destino" :options="destinationCodeOptions"></UiSelect>
                    <UiInput v-model="debugForm.appraisal" label="Avalúo catastral" type="number" :min="0" step="1000"></UiInput>
                </UiFormGrid>
                <div>
                    <UiButton :disabled="debugLoading" :label="debugLoading ? 'Calculando…' : 'Probar tarifas'" @click="runDebug"></UiButton>
                </div>

                <!-- Results -->
                <div v-if="debugResult" class="flex flex-col gap-2">
                    <p class="text-note text-muted">
                        Resultados para el año <strong>{{ debugResult.year }}</strong>,
                        avalúo <strong>{{ formatFloat(debugResult.appraisal) }}</strong>
                        — {{ debugResult.rates.filter(r => r.would_apply).length }} de {{ debugResult.rates.length }} tarifas aplican.
                    </p>
                    <div v-for="rate in debugResult.rates" :key="rate.id" class="flex flex-col gap-1 rounded-control border border-line p-2 text-note">
                        <div class="flex items-center justify-between">
                            <span class="font-medium">{{ rateSettingTypeLabels[rate.type] ?? rate.type }}</span>
                            <UiBadge :tone="rate.would_apply ? 'success' : 'neutral'" :label="rate.would_apply ? 'Aplica' : 'No aplica'"></UiBadge>
                        </div>
                        <div class="text-muted">
                            Tasa: {{ formatFloat(rate.value) }} / {{ rate.divisor ?? 1 }} = {{ formatFloat(rate.effective_rate * 100) }}‰
                            <span v-if="rate.would_apply" class="ml-2 text-copy">
                                → Impuesto base: <strong>{{ formatFloat(rate.base_tax) }}</strong>
                            </span>
                        </div>
                        <div v-if="rate.filters.length > 0" class="flex flex-wrap gap-1">
                            <UiBadge
                                v-for="f in rate.filters"
                                :key="f.id"
                                :tone="f.matched ? 'success' : 'danger'"
                                :label="`${filterTypeShortLabels[f.type] ?? f.type}: ${f.matched ? '✓' : '✗'}`"
                            ></UiBadge>
                        </div>
                        <div v-else class="italic text-muted">Sin filtros — aplica a todos los predios.</div>
                    </div>
                </div>
            </div>
        </UiPanel>
    </Layout>
</template>
