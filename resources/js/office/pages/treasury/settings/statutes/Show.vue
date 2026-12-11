<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { ref, reactive, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ActiveToggle from '@/office/components/status/ActiveToggle.vue';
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

// Hover popover (caps)
const hoveredModifier = ref<{ label: string; detail: string } | null>(null);
const popoverPos = ref({ x: 0, y: 0 });

function showPopover(e: MouseEvent, label: string, detail: string) {
    hoveredModifier.value = { label, detail };
    popoverPos.value = { x: e.clientX + 14, y: e.clientY - 8 };
}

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
        if (debugForm.stratum !== null) { params.set('stratum', String(debugForm.stratum)); }
        if (debugForm.property_type_id !== null) { params.set('property_type_id', String(debugForm.property_type_id)); }
        if (debugForm.economic_destination_id !== null) { params.set('economic_destination_id', String(debugForm.economic_destination_id)); }
        if (debugForm.economic_destination_code) { params.set('economic_destination_code', debugForm.economic_destination_code); }
        if (debugForm.appraisal !== null) { params.set('appraisal', String(debugForm.appraisal)); }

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

<style scoped>
.badge-cursor-default { cursor: default; }
</style>

<template>
    <Layout :title="statute.name">
        <template #actions>
            <ActionButtons create-route="office.treasury.property_tax_settings.statutes.create" :create-href="statutesRoutes.create().url" :search-href="statutesRoutes.index().url"></ActionButtons>
        </template>

        <!-- Statute summary -->
        <div class="card mb-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <h6 class="card-title mb-0 fw-semibold">Detalles del Estatuto</h6>
                    <button v-if="can('treasury.statutes.manage')" type="button" class="btn btn-sm btn-outline-secondary" @click="router.get(editStatute(statute))">
                        Editar
                    </button>
                </div>
                <div class="row g-2 small">
                    <div class="col-auto">
                        <span class="text-muted">Vigencia:</span>
                        {{ statute.applies_from_year ?? '—' }}
                        <template v-if="statute.applies_from_month"> / {{ formatMonth(statute.applies_from_month) }}</template>
                        —
                        {{ statute.applies_to_year ?? '∞' }}
                        <template v-if="statute.applies_to_month"> / {{ formatMonth(statute.applies_to_month) }}</template>
                    </div>
                    <div class="col-auto">
                        <span class="text-muted">Inicio interés:</span>
                        {{ statute.interest_start_year ?? '—' }}
                        <template v-if="statute.interest_start_month"> / {{ formatMonth(statute.interest_start_month) }}</template>
                    </div>
                    <div class="col-auto">
                        <span class="text-muted">Desc. incentivo en deuda:</span>
                        <span :class="statute.has_incentive_discount_on_debt ? 'text-success' : 'text-danger'">
                            {{ statute.has_incentive_discount_on_debt ? 'Sí' : 'No' }}
                        </span>
                    </div>
                    <div v-if="statute.administrative_charge" class="col-auto">
                        <span class="text-muted">Cargo adm.:</span>
                        {{ formatFloat(statute.administrative_charge) }}
                    </div>
                    <div class="col-auto">
                        <span :class="['badge', statute.is_active ? 'bg-success' : 'bg-secondary']">
                            {{ statute.is_active ? 'Activo' : 'Inactivo' }}
                        </span>
                    </div>
                </div>
            </div>
        </div>

        <!-- Concepts section -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="mb-0 fw-semibold">Conceptos ({{ statute.concepts.length }})</h6>
            <button
                v-if="can('treasury.concepts.manage')"
                type="button"
                class="btn btn-sm btn-primary"
                @click="router.get(createConcept({ statute_id: statute.id }))"
            >
                + Agregar concepto
            </button>
        </div>

        <template v-if="sortedConcepts.length > 0">
            <div class="mb-4">
            <ResourceTable
                :items="sortedConcepts"
                empty-title="Sin conceptos."
                empty-message=""
            >
                <template #headers>
                    <th>Tipo</th>
                    <th class="text-end">Valor mínimo</th>
                    <th>Concepto padre</th>
                    <th class="text-center">Tarifas</th>
                    <th>Topes</th>
                    <th>Opciones</th>
                    <th>Estado</th>
                    <th>Acciones</th>
                </template>
                <template #rows="{ items }">
                    <tr v-for="concept in items" :key="concept.id">
                        <td class="fw-medium">{{ concept.type_label }}</td>
                        <td class="text-end">
                            {{ concept.min_value !== null ? formatCurrency(Number(concept.min_value)) : '—' }}
                        </td>
                        <td>{{ concept.parent?.type_label ?? '—' }}</td>
                        <td class="text-center">
                            <span class="badge bg-secondary">{{ concept.rates?.length ?? 0 }}</span>
                        </td>
                        <td>
                            <span
                                v-for="c in concept.caps"
                                :key="c.id"
                                class="badge bg-warning text-dark me-1 badge-xs badge-cursor-default"
                                @mouseenter="(e) => showPopover(e, capTypeLabels[c.type] ?? c.type, buildCapDetail(c))"
                                @mouseleave="hoveredModifier = null"
                            >{{ capTypeShortLabels[c.type] ?? c.type }}</span>
                            <span v-if="!concept.caps?.length" class="text-muted small">—</span>
                        </td>
                        <td class="text-center small">
                            <span v-if="concept.has_interest" class="badge bg-light text-dark border me-1 badge-xs">Interés</span>
                            <span v-if="concept.has_interest_discount" class="badge bg-light text-dark border me-1 badge-xs">Desc. interés</span>
                            <span v-if="concept.has_incentive_discount" class="badge bg-light text-dark border badge-xs">Desc. incentivo</span>
                        </td>
                        <ActiveToggle
                            permission="treasury.concepts.manage"
                            v-model="concept.is_active"
                            @update:model-value="router.patch(conceptActiveToggle(concept))"
                        ></ActiveToggle>
                        <td class="text-nowrap">
                            <button v-if="can('treasury.concepts.manage')" type="button" class="btn btn-sm btn-outline-secondary me-1" @click="router.get(editConcept(concept))">
                                Editar
                            </button>
                            <ConfirmAction
                                permission="treasury.concepts.manage"
                                label="Eliminar"
                                message="¿Eliminar este concepto?"
                                @confirm="router.delete(destroyConcept(concept))"
                            ></ConfirmAction>
                        </td>
                    </tr>
                </template>
            </ResourceTable>
            </div>
        </template>
        <p v-else class="text-muted small mb-4">Este estatuto no tiene conceptos. Agrega uno para configurar el cálculo del impuesto.</p>

        <!-- Debug panel -->
        <div class="card mt-2">
            <div class="card-header card-header-toggle d-flex justify-content-between align-items-center" @click="debugVisible = !debugVisible">
                <span class="fw-semibold small">Probar tarifas</span>
                <span class="text-muted small">{{ debugVisible ? '▲ Ocultar' : '▼ Mostrar' }}</span>
            </div>
            <div v-show="debugVisible" class="card-body">
                <p class="text-muted small mb-3">
                    Ingresa los atributos de un predio para ver cuáles tarifas de este estatuto aplicarían y cuál sería el impuesto base estimado.
                </p>
                <div class="row g-2 mb-3">
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Año</label>
                        <input v-model.number="debugForm.year" type="number" class="form-control form-control-sm" :min="2000" :max="2100">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Estrato</label>
                        <input v-model.number="debugForm.stratum" type="number" class="form-control form-control-sm" :min="1" :max="6">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Tipo de predio</label>
                        <select v-model.number="debugForm.property_type_id" class="form-select form-select-sm">
                            <option :value="null">— Ninguno —</option>
                            <option v-for="pt in propertyTypes" :key="pt.id" :value="pt.id">{{ pt.name }} ({{ pt.code }})</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Destino económico</label>
                        <select v-model.number="debugForm.economic_destination_id" class="form-select form-select-sm">
                            <option :value="null">— Ninguno —</option>
                            <option v-for="dest in economicDestinations" :key="dest.id" :value="dest.id">{{ dest.name }}</option>
                        </select>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label small mb-1">Código destino</label>
                        <select v-model="debugForm.economic_destination_code" class="form-select form-select-sm">
                            <option value="">— Ninguno —</option>
                            <option value="R">R — Residencial</option>
                            <option value="S">S — VIS</option>
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label small mb-1">Avalúo catastral</label>
                        <input v-model.number="debugForm.appraisal" type="number" class="form-control form-control-sm" :min="0" step="1000">
                    </div>
                </div>
                <button
                    type="button"
                    class="btn btn-sm btn-outline-primary"
                    :disabled="debugLoading"
                    @click="runDebug"
                >
                    {{ debugLoading ? 'Calculando…' : 'Probar tarifas' }}
                </button>

                <!-- Results -->
                <div v-if="debugResult" class="mt-3">
                    <p class="small text-muted mb-2">
                        Resultados para el año <strong>{{ debugResult.year }}</strong>,
                        avalúo <strong>{{ formatFloat(debugResult.appraisal) }}</strong>
                        — {{ debugResult.rates.filter(r => r.would_apply).length }} de {{ debugResult.rates.length }} tarifas aplican.
                    </p>
                    <div v-for="rate in debugResult.rates" :key="rate.id" class="border rounded p-2 mb-2 small">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="fw-medium">{{ rateSettingTypeLabels[rate.type] ?? rate.type }}</span>
                            <span :class="['badge', rate.would_apply ? 'bg-success' : 'bg-secondary']">
                                {{ rate.would_apply ? 'Aplica' : 'No aplica' }}
                            </span>
                        </div>
                        <div class="text-muted mb-1">
                            Tasa: {{ formatFloat(rate.value) }} / {{ rate.divisor ?? 1 }} = {{ formatFloat(rate.effective_rate * 100) }}‰
                            <span v-if="rate.would_apply" class="ms-2 text-dark">
                                → Impuesto base: <strong>{{ formatFloat(rate.base_tax) }}</strong>
                            </span>
                        </div>
                        <div v-if="rate.filters.length > 0" class="d-flex flex-wrap gap-1">
                            <span
                                v-for="f in rate.filters"
                                :key="f.id"
                                :class="['badge', f.matched ? 'bg-success-subtle text-success' : 'bg-danger-subtle text-danger']"
                            >
                                {{ filterTypeShortLabels[f.type] ?? f.type }}: {{ f.matched ? '✓' : '✗' }}
                            </span>
                        </div>
                        <div v-else class="text-muted fst-italic">Sin filtros — aplica a todos los predios.</div>
                    </div>
                </div>
            </div>
        </div>
    </Layout>

    <!-- Hover popover (teleported to body to avoid overflow clipping) -->
    <Teleport to="body">
        <div
            v-if="hoveredModifier"
            class="priv-cap-tooltip"
            :style="{ top: popoverPos.y + 'px', left: popoverPos.x + 'px' }"
        >
            <div class="fw-semibold mb-1">{{ hoveredModifier.label }}</div>
            <div class="text-muted-priv">{{ hoveredModifier.detail }}</div>
        </div>
    </Teleport>
</template>
