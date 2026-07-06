<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ActiveToggle from '@/private/components/status/ActiveToggle.vue';
import { index, edit as editStatute } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/StatuteController';
import { create as createRate, edit as editRate, activeToggle as rateActiveToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/RateSettingController';
import { formatMonth, formatFloat } from '@/private/formatting';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';
import type { PropertyTaxRateSetting } from '@/private/types/treasury/settings/PropertyTaxRateSetting';
import type { PropertyTaxRateFilter } from '@/private/types/treasury/settings/PropertyTaxRateFilter';
import type { PropertyTaxRateCap } from '@/private/types/treasury/settings/PropertyTaxRateCap';

type RateSettingWithModifiers = PropertyTaxRateSetting & {
    filters: PropertyTaxRateFilter[];
    caps: PropertyTaxRateCap[];
};

type StatuteWithRates = PropertyTaxStatute & {
    rates: RateSettingWithModifiers[];
};

defineProps<{ statute: StatuteWithRates }>();

const rateTypeLabels: Record<string, string> = {
    property: 'Predial',
    fire_department: 'Bomberos',
    environmental: 'Ambiental',
    street_lighting: 'Alumbrado Público',
};

const filterTypeShortLabels: Record<string, string> = {
    stratum_matches: 'Estrato',
    property_type_matches: 'Tipo predio',
    economic_destination_matches: 'Destino econ.',
    economic_destination_code_matches: 'Código destino',
    appraisal_in_fiscal_unit_range: 'Rango UF',
};

const capTypeShortLabels: Record<string, string> = {
    prev_amount_percentage: '% monto ant.',
    prev_amount_percentage_increase: '% incremento',
    law44_of_1990: 'Ley 44/90',
    law1995_of_2019: 'Ley 1995/19',
};
</script>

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

        <!-- Rate settings section -->
        <div class="d-flex justify-content-between align-items-center mb-3">
            <h6 class="mb-0 fw-semibold">Tarifas ({{ statute.rates.length }})</h6>
            <button
                type="button"
                class="btn btn-sm btn-primary"
                @click="router.get(createRate({ statute_id: statute.id }))"
            >
                + Agregar tarifa
            </button>
        </div>

        <ResourceTable
            :items="statute.rates"
            empty-title="Este estatuto no tiene tarifas."
            empty-message="Agrega una tarifa para configurar el cálculo del impuesto."
        >
            <template #headers>
                <th>Tipo</th>
                <th class="text-end">Valor</th>
                <th class="text-end">Divisor</th>
                <th>Vigencia</th>
                <th>Filtros</th>
                <th>Topes</th>
                <th>Opciones</th>
                <th>Estado</th>
                <th>Acciones</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="rate in items" :key="rate.id">
                    <td>{{ rateTypeLabels[rate.type] ?? rate.type }}</td>
                    <td class="text-end">{{ formatFloat(rate.value) }}</td>
                    <td class="text-end">{{ rate.divisor ?? '—' }}</td>
                    <td class="text-center small">
                        {{ rate.applies_from_year }}
                        <template v-if="rate.applies_to_year"> – {{ rate.applies_to_year }}</template>
                        <span class="text-muted"> ({{ formatMonth(rate.applies_from_month).slice(0, 3) }})</span>
                    </td>
                    <td>
                        <span
                            v-for="f in rate.filters"
                            :key="f.id"
                            class="badge bg-info text-dark me-1"
                            style="font-size: 0.7rem;"
                        >{{ filterTypeShortLabels[f.type] ?? f.type }}</span>
                        <span v-if="!rate.filters?.length" class="text-muted small">—</span>
                    </td>
                    <td>
                        <span
                            v-for="c in rate.caps"
                            :key="c.id"
                            class="badge bg-warning text-dark me-1"
                            style="font-size: 0.7rem;"
                        >{{ capTypeShortLabels[c.type] ?? c.type }}</span>
                        <span v-if="!rate.caps?.length" class="text-muted small">—</span>
                    </td>
                    <td class="text-center small">
                        <span v-if="rate.has_interest" class="badge bg-light text-dark border me-1" style="font-size: 0.65rem;">Interés</span>
                        <span v-if="rate.has_incentive_discount" class="badge bg-light text-dark border" style="font-size: 0.65rem;">Desc.</span>
                    </td>
                    <ActiveToggle
                        v-model="rate.is_active"
                        @update:model-value="router.patch(rateActiveToggle(rate))"
                    ></ActiveToggle>
                    <td>
                        <button type="button" class="btn btn-sm btn-outline-secondary" @click="router.get(editRate(rate))">
                            Editar
                        </button>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
