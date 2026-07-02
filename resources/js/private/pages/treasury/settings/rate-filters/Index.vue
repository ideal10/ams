<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import RowActions from '@/private/components/tables/RowActions.vue';
import ConfirmAction from '@/private/components/actions/ConfirmAction.vue';
import { create, edit, destroy } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/RateFilterController';
import type { PropertyTaxRateFilter } from '@/private/types/treasury/settings/PropertyTaxRateFilter';
import type { PropertyTaxRateFilterType } from '@/private/types/treasury/settings/PropertyTaxRateFilterType';

type RateFilterWithCount = PropertyTaxRateFilter & { rates_count: number };

const props = defineProps<{
    rateFilters: RateFilterWithCount[];
    typeLabels: Record<string, string>;
}>();

function valuesSummary(filter: PropertyTaxRateFilter): string {
    if (!filter.values || filter.values.length === 0) {
        return '—';
    }
    if (filter.type === PropertyTaxRateFilterType.ECONOMIC_DESTINATION_CODE_MATCHES) {
        return filter.values.map(String).join(', ');
    }
    return filter.values.map(String).join(', ');
}
</script>

<template>
    <Layout title="Filtros de Tarifa">
        <template #actions>
            <ActionButtons enable-create disable-go-back @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceTable
            :items="rateFilters"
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
                        <span class="badge bg-secondary">{{ filter.rates_count }}</span>
                    </td>
                    <td>
                        <div class="d-flex align-items-center gap-1">
                            <button type="button" class="btn btn-sm btn-outline-secondary" @click="router.get(edit(filter))">
                                Editar
                            </button>
                            <ConfirmAction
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
