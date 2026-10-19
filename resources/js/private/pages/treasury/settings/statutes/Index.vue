<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import RowActions from '@/private/components/tables/RowActions.vue';
import ActiveToggle from '@/private/components/status/ActiveToggle.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import { create, show, edit, destroy, activeToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/StatuteController';
import { formatMonth } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';

defineProps<{ statutes: LengthAwarePaginator<PropertyTaxStatute & { rates_count: number }> }>();

const { state } = useTableState({ year: undefined });

const { can } = usePermissions();
</script>

<template>
    <Layout title="Estatutos Prediales">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.statutes.manage')" disable-go-back @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-year" v-model="state.year" label="Año" type="number"></FilterField>
        </ResourceFilters>

        <ResourceTable
            :paginator="statutes"
            empty-title="No hay estatutos para los filtros actuales."
            empty-message="Ajusta los filtros o crea un nuevo estatuto."
        >
            <template #headers>
                <th>Id</th>
                <th>Nombre</th>
                <th class="text-center">Tarifas</th>
                <th>Vigencia Inicial</th>
                <th>Vigencia Final</th>
                <th>Inicio Interés</th>
                <th>Descuento Incentivo</th>
                <th>Acciones</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="statute in items" :key="statute.id">
                    <td class="text-center">{{ statute.id }}</td>
                    <td>
                        <button type="button" class="btn btn-link p-0 text-start fw-medium" @click="router.get(show(statute))">
                            {{ statute.name }}
                        </button>
                    </td>
                    <td class="text-center">
                        <span class="badge bg-secondary">{{ statute.rates_count }}</span>
                    </td>
                    <td class="text-center">{{ statute.applies_from_year ?? '—' }}</td>
                    <td class="text-center">{{ statute.applies_to_year ?? '—' }}</td>
                    <td class="text-center">
                        {{ statute.interest_start_year ?? '—' }}
                        <span v-if="statute.interest_start_month"> / {{ formatMonth(statute.interest_start_month) }}</span>
                    </td>
                    <td class="text-center">
                        <span :class="statute.has_incentive_discount_on_debt ? 'text-success' : 'text-danger'">
                            {{ statute.has_incentive_discount_on_debt ? 'Sí' : 'No' }}
                        </span>
                    </td>
                    <RowActions
                        permission="treasury.statutes.manage"
                        @edit="router.get(edit(statute))"
                        show-delete
                        delete-label="Eliminar"
                        @delete="router.delete(destroy(statute))"
                    ></RowActions>
                    <ActiveToggle
                        permission="treasury.statutes.manage"
                        v-model="statute.is_active"
                        @update:model-value="router.patch(activeToggle(statute))"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
