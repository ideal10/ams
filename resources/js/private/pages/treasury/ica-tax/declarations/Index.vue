<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { usePermissions } from '@/private/composables/usePermissions';
import Layout from '@/private/layouts/IcaTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import { formatCurrency } from '@/private/formatting';
import { create, show } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/DeclarationController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { Declaration } from '@/private/types/treasury/ica-tax/Declaration';

defineProps<{ declarations: LengthAwarePaginator<Declaration> }>();

const { state } = useTableState({ year: undefined, taxpayer: undefined });

const { can } = usePermissions();
</script>

<template>
    <Layout title="Declaraciones ICA">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.ica_declarations.create')" disable-go-back @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-year" v-model="state.year" label="Año" type="number"></FilterField>
            <FilterField id="filter-taxpayer" v-model="state.taxpayer" label="Identificación"></FilterField>
        </ResourceFilters>

        <ResourceTable
            :paginator="declarations"
            empty-title="No hay declaraciones para los filtros actuales."
            empty-message="Ajusta los filtros o crea una nueva declaración."
        >
            <template #headers>
                <th>Vigencia</th>
                <th>Identificación</th>
                <th>Modo</th>
                <th class="text-end">Total</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="declaration in items" :key="declaration.id">
                    <td>{{ declaration.fiscal_year }}</td>
                    <td>{{ declaration.taxpayer_identification_number }}</td>
                    <td>{{ declaration.calculation_mode === 'automatic' ? 'Automático' : 'Manual' }}</td>
                    <td class="text-end fw-bold">{{ formatCurrency(declaration.total) }}</td>
                    <td>
                        <Link v-if="declaration.id" :href="show(declaration).url" class="btn btn-outline-primary btn-sm">
                            Ver
                        </Link>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
