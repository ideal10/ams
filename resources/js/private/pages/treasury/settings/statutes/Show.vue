<script setup lang="ts">
import { ref, reactive, computed } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ActiveToggle from '@/private/components/status/ActiveToggle.vue';
import { index, edit as editStatute, debug as debugStatute } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/StatuteController';
import { create as createRate, edit as editRate, activeToggle as rateActiveToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ConceptController';
import { formatMonth, formatFloat } from '@/private/formatting';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';
import type { PropertyTaxConcept } from '@/private/types/treasury/settings/PropertyTaxConcept';
import type { PropertyTaxConceptRate } from '@/private/types/treasury/settings/PropertyTaxConceptRate';
import type { PropertyTaxConceptRateFilter } from '@/private/types/treasury/settings/PropertyTaxConceptRateFilter';
import type { PropertyTaxConceptCap } from '@/private/types/treasury/settings/PropertyTaxConceptCap';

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

const rateTypeLabels: Record<string, string> = {
    property: 'Predial',
    fire_department: 'Bomberos',
    environmental: 'Ambiental',
    street_lighting: 'Alumbrado Público',
};

const filterTypeLabels: Record<string, string> = {
    stratum_matches: 'Estrato coincide',
    property_type_matches: 'Tipo de predio',
    economic_destination_matches: 'Destino económico',
    economic_destination_code_matches: 'Código de destino económico',
    appraisal_in_fiscal_unit_range: 'Avalúo en rango de unidad fiscal',
};

const filterTypeShortLabels: Record<string, string> = {
    stratum_matches: 'Estrato',
    property_type_matches: 'Tipo predio',
    economic_destination_matches: 'Destino econ.',
    economic_destination_code_matches: 'Código destino',
    appraisal_in_fiscal_unit_range: 'Rango UF',
};

const capTypeLabels: Record<string, string> = {
    prev_amount_percentage: '% monto anterior',
    prev_amount_percentage_increase: '% incremento',
    law44_of_1990: 'Ley 44 de 1990',
    law1995_of_2019: 'Ley 1995 de 2019',
};

const capTypeShortLabels: Record<string, string> = {
    prev_amount_percentage: '% monto ant.',
    prev_amount_percentage_increase: '% incremento',
    law44_of_1990: 'Ley 44/90',
    law1995_of_2019: 'Ley 1995/19',
};

// Grouped + sorted concepts
const rateGroups = computed(() => {
    const order = ['property', 'fire_department', 'environmental', 'street_lighting'];
    return order
        .map((type) => ({
            type,
            label: rateTypeLabels[type] ?? type,
            concepts: props.statute.concepts
                .filter((c) => c.type === type)
                .slice()
                .sort((a, b) => (a.rates?.[0]?.value ?? 0) - (b.rates?.[0]?.value ?? 0)),
        }))
        .filter((g) => g.concepts.length > 0);
});

const activeTab = ref(rateGroups.value[0]?.type ?? 'property');

// Hover popover
const hoveredModifier = ref<{ label: string; detail: string } | null>(null);
const popoverPos = ref({ x: 0, y: 0 });

function showPopover(e: MouseEvent, label: string, detail: string) {
    hoveredModifier.value = { label, detail };
    popoverPos.value = { x: e.clientX + 14, y: e.clientY - 8 };
}

function buildFilterDetail(f: PropertyTaxConceptRateFilter): string {
    const values = f.values as (string | number)[];
    switch (f.type) {
        case 'stratum_matches':
            return 'Estratos: ' + values.join(', ');
        case 'property_type_matches':
            return values
                .map((id) => props.propertyTypes.find((pt) => pt.id === id)?.name ?? String(id))
                .join(', ');
        case 'economic_destination_matches':
            return values
                .map((id) => props.economicDestinations.find((d) => d.id === id)?.name ?? String(id))
                .join(', ');
        case 'economic_destination_code_matches':
            return 'Códigos: ' + values.join(', ');
        case 'appraisal_in_fiscal_unit_range':
            return values
                .map((id) => props.fiscalUnitRanges.find((r) => r.id === id)?.name ?? String(id))
                .join(', ');
        default:
            return values.join(', ');
    }
}

function buildCapDetail(c: PropertyTaxConceptCap): string {
    const values = c.values as number[];
    if (c.type === 'prev_amount_percentage' || c.type === 'prev_amount_percentage_increase') {
        return 'Porcentaje: ' + (values[0] ?? '—') + '%';
    }
    return 'Sin parámetros adicionales';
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
</script>

<style scoped>
.badge-cursor-default { cursor: default; }
</style>

<template>
    <Layout :title="statute.name">
        <template #actions>
            <ActionButtons enable-go-back @go-back="router.get(index())"></ActionButtons>
        </template>

        <!-- Statute summary -->
        <div class="card mb-4">
            <div class="card-body">
                <div class="d-flex justify-content-between align-items-start mb-2">
                    <h6 class="card-title mb-0 fw-semibold">Detalles del Estatuto</h6>
                    <button type="button" class="btn btn-sm btn-outline-secondary" @click="router.get(editStatute(statute))">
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
            <h6 class="mb-0 fw-semibold">Tarifas ({{ statute.concepts.length }})</h6>
            <button
                type="button"
                class="btn btn-sm btn-primary"
                @click="router.get(createRate({ statute_id: statute.id }))"
            >
                + Agregar tarifa
            </button>
        </div>

        <template v-if="rateGroups.length > 0">
            <!-- Tab nav -->
            <ul class="nav nav-tabs mb-0">
                <li v-for="g in rateGroups" :key="g.type" class="nav-item">
                    <button
                        type="button"
                        :class="['nav-link', activeTab === g.type ? 'active' : '']"
                        @click="activeTab = g.type"
                    >
                        {{ g.label }}
                        <span class="badge bg-secondary ms-1">{{ g.concepts.length }}</span>
                    </button>
                </li>
            </ul>

            <!-- Tab panes -->
            <div class="border border-top-0 rounded-bottom mb-4">
                <div v-for="g in rateGroups" v-show="activeTab === g.type" :key="g.type">
                <ResourceTable
                    :items="g.concepts"
                    empty-title="Sin tarifas."
                    empty-message=""
                >
                    <template #headers>
                        <th class="text-end">Valor</th>
                        <th class="text-end">Divisor</th>
                        <th class="text-end">Tasa efectiva</th>
                        <th>Vigencia</th>
                        <th>Filtros</th>
                        <th>Topes</th>
                        <th>Opciones</th>
                        <th>Estado</th>
                        <th>Acciones</th>
                    </template>
                    <template #rows="{ items }">
                        <tr v-for="concept in items" :key="concept.id">
                            <td class="text-end">{{ formatFloat(concept.rates?.[0]?.value ?? 0) }}</td>
                            <td class="text-end">{{ concept.rates?.[0]?.divisor ?? '—' }}</td>
                            <td class="text-end text-muted small">
                                <template v-if="concept.rates?.[0]?.divisor">
                                    {{ formatFloat((concept.rates[0].value / concept.rates[0].divisor!) * 100) }}%
                                </template>
                                <template v-else>—</template>
                            </td>
                            <td class="text-center small">
                                {{ concept.rates?.[0]?.applies_from_year }}
                                <template v-if="concept.rates?.[0]?.applies_to_year"> – {{ concept.rates[0].applies_to_year }}</template>
                                <span class="text-muted"> ({{ formatMonth(concept.rates?.[0]?.applies_from_month).slice(0, 3) }})</span>
                            </td>
                            <td>
                                <span
                                    v-for="f in concept.rates?.[0]?.filters"
                                    :key="f.id"
                                    class="badge bg-info text-dark me-1 badge-xs badge-cursor-default"
                                    @mouseenter="(e) => showPopover(e, filterTypeLabels[f.type] ?? f.type, buildFilterDetail(f))"
                                    @mouseleave="hoveredModifier = null"
                                >{{ filterTypeShortLabels[f.type] ?? f.type }}</span>
                                <span v-if="!concept.rates?.[0]?.filters?.length" class="text-muted small">—</span>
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
                                <span v-if="concept.has_incentive_discount" class="badge bg-light text-dark border badge-xs">Desc.</span>
                            </td>
                            <ActiveToggle
                                v-model="concept.is_active"
                                @update:model-value="router.patch(rateActiveToggle(concept))"
                            ></ActiveToggle>
                            <td>
                                <button type="button" class="btn btn-sm btn-outline-secondary" @click="router.get(editRate(concept))">
                                    Editar
                                </button>
                            </td>
                        </tr>
                    </template>
                </ResourceTable>
                </div>
            </div>
        </template>
        <p v-else class="text-muted small mb-4">Este estatuto no tiene tarifas. Agrega una para configurar el cálculo del impuesto.</p>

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
                            <span class="fw-medium">{{ rateTypeLabels[rate.type] ?? rate.type }}</span>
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
