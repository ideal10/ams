<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { usePermissions } from '@/private/composables/usePermissions';
import Layout from '@/private/layouts/IcaTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import ActiveToggle from '@/private/components/status/ActiveToggle.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import { create, edit, activeToggle } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/ConceptController';
import { formatFloat } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { ICATaxConcept } from '@/private/types/treasury/settings/ICATaxConcept';

defineProps<{ concepts: LengthAwarePaginator<ICATaxConcept> }>();

const { state } = useTableState({ year: undefined });

const { can } = usePermissions();
</script>

<template>
    <Layout title="Tarifas ICA">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.ica_concepts.manage')" disable-go-back @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-year" v-model="state.year" label="Año" type="number"></FilterField>
        </ResourceFilters>

        <ResourceTable
            :paginator="concepts"
            empty-title="No hay tarifas ICA para los filtros actuales."
            empty-message="Ajusta los filtros o crea una nueva tarifa."
        >
            <template #headers>
                <th>Id</th>
                <th>Tipo</th>
                <th class="text-end">Tarifa</th>
                <th>Vigencia</th>
                <th>Concepto legado</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="rs in items" :key="rs.id" class="cursor-pointer" @dblclick="can('treasury.ica_concepts.manage') && router.get(edit(rs))">
                    <td class="text-center">{{ rs.id }}</td>
                    <td>{{ rs.type_label }}</td>
                    <td class="text-end">{{ formatFloat(rs.value) }}</td>
                    <td class="text-center">{{ rs.applies_from_year }} – {{ rs.applies_to_year ?? '∞' }}</td>
                    <td class="text-center">{{ rs.legacy_concept_code ?? '—' }}</td>
                    <ActiveToggle
                        permission="treasury.ica_concepts.manage"
                        v-model="rs.is_active"
                        @update:model-value="router.patch(activeToggle(rs))"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
