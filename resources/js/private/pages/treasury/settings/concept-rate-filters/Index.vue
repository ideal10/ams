<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import RowActions from '@/private/components/tables/RowActions.vue';
import ConfirmAction from '@/private/components/actions/ConfirmAction.vue';
import { create, edit, destroy } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ConceptRateFilterController';
import { PropertyTaxConceptRateFilterType } from '@/private/types/treasury/settings/PropertyTaxConceptRateFilterType';
import type { PropertyTaxConceptRateFilter } from '@/private/types/treasury/settings/PropertyTaxConceptRateFilter';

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
</script>

<template>
    <Layout title="Filtros de Tarifa">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.concept_rate_filters.manage')" disable-go-back @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceTable
            :items="conceptRateFilters"
            empty-title="No hay filtros de tarifa."
            empty-message="Crea un filtro para condicionar la aplicación de tarifas."
        >
            <template #headers>
                <th>Id</th>
                <th>Tipo</th>
                <th>Valores</th>
                <th class="text-center">Tarifas</th>
                <th>Acciones</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="filter in items" :key="filter.id">
                    <td class="text-center">{{ filter.id }}</td>
                    <td>{{ typeLabels[filter.type] ?? filter.type }}</td>
                    <td class="text-muted small">{{ valuesSummary(filter) }}</td>
                    <td class="text-center">
                        <span class="badge bg-secondary">{{ filter.concept_rates_count }}</span>
                    </td>
                    <td>
                        <div class="d-flex align-items-center gap-1">
                            <button v-if="can('treasury.concept_rate_filters.manage')" type="button" class="btn btn-sm btn-outline-secondary" @click="router.get(edit(filter))">
                                Editar
                            </button>
                            <ConfirmAction
                                permission="treasury.concept_rate_filters.manage"
                                label="Eliminar"
                                message="¿Eliminar este filtro?"
                                @confirm="router.delete(destroy(filter))"
                            ></ConfirmAction>
                        </div>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
