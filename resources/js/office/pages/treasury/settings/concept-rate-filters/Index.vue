<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiBadge, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ActionButton from '@/office/components/actions/ActionButton.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import { create, edit, destroy } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptRateFilterController';
import { PropertyTaxConceptRateFilterType } from '@/office/types/treasury/settings/PropertyTaxConceptRateFilterType';
import type { PropertyTaxConceptRateFilter } from '@/office/types/treasury/settings/PropertyTaxConceptRateFilter';

type ConceptRateFilterWithCount = PropertyTaxConceptRateFilter & { concept_rates_count: number };

const props = defineProps<{
    conceptRateFilters: ConceptRateFilterWithCount[];
    typeLabels: Record<string, string>;
}>();

function valuesSummary(filter: PropertyTaxConceptRateFilter): string {
    if (!filter.values || filter.values.length === 0) {
        return '—';
    }
    if (filter.type === PropertyTaxConceptRateFilterType.ECONOMIC_DESTINATION_CODE_MATCHES) {
        return filter.values.map(String).join(', ');
    }
    return filter.values.map(String).join(', ');
}

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'id', label: 'Id', align: 'center', fit: true },
    { key: 'type', label: 'Tipo', format: (value) => props.typeLabels[value] ?? value },
    { key: 'values', label: 'Valores' },
    { key: 'concept_rates_count', label: 'Tarifas', align: 'center' },
    { key: 'actions', label: 'Acciones', fit: true },
];

function openFilter(filter: ConceptRateFilterWithCount): void {
    if (can('treasury.concept_rate_filters.manage')) {
        router.get(edit(filter));
    }
}
</script>

<template>
    <Layout title="Filtros de Tarifa">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.concept_rate_filters.manage')" @create="router.get(create())"></ActionButtons>
        </template>

        <UiTable
            fill
            openable
            :columns="columns"
            :rows="conceptRateFilters"
            empty="No hay filtros de tarifa. Crea un filtro para condicionar la aplicación de tarifas."
            @open="openFilter"
        >
            <template #cell-values="{ row }">
                <span class="text-note text-muted">{{ valuesSummary(row) }}</span>
            </template>
            <template #cell-concept_rates_count="{ value }">
                <UiBadge :label="value"></UiBadge>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex items-center gap-1">
                    <ActionButton v-if="can('treasury.concept_rate_filters.manage')" label="Editar" @click="router.get(edit(row))"></ActionButton>
                    <ConfirmAction
                        permission="treasury.concept_rate_filters.manage"
                        label="Eliminar"
                        message="¿Eliminar este filtro?"
                        @confirm="router.delete(destroy(row))"
                    ></ConfirmAction>
                </div>
            </template>
        </UiTable>
    </Layout>
</template>
