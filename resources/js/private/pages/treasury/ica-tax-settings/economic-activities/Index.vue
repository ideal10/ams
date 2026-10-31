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
import { create, edit, activeToggle } from '@/actions/App/Private/Http/Controllers/Treasury/ICATax/EconomicActivityController';
import { formatFloat } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { ICATaxEconomicActivity } from '@/private/types/treasury/settings/ICATaxEconomicActivity';

defineProps<{
    economicActivities: LengthAwarePaginator<ICATaxEconomicActivity>;
    versions: number[];
}>();

const { state } = useTableState({ version: undefined });

const { can } = usePermissions();
</script>

<template>
    <Layout title="Actividades Económicas (CIIU)">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.ica_economic_activities.manage')" @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceFilters>
            <div class="col-12 col-sm-auto">
                <label class="form-label form-label-sm mb-1" for="filter-version">Versión CIIU</label>
                <select id="filter-version" class="form-select form-select-sm" v-model="state.version">
                    <option :value="undefined">Todas</option>
                    <option v-for="version in versions" :key="version" :value="version">{{ version }}</option>
                </select>
            </div>
        </ResourceFilters>

        <ResourceTable
            :paginator="economicActivities"
            empty-title="No hay actividades económicas registradas."
            empty-message="Importa el catálogo CIIU o crea una actividad económica."
        >
            <template #headers>
                <th>Id</th>
                <th>Código</th>
                <th>Nombre</th>
                <th class="text-end">Tarifa</th>
                <th>Versión</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="activity in items" :key="activity.id" class="cursor-pointer" @dblclick="can('treasury.ica_economic_activities.manage') && router.get(edit(activity))">
                    <td class="text-center">{{ activity.id }}</td>
                    <td class="text-center">{{ activity.code }}</td>
                    <td>{{ activity.name }}</td>
                    <td class="text-end">{{ formatFloat(activity.rate) }}</td>
                    <td class="text-center">{{ activity.version }}</td>
                    <ActiveToggle
                        permission="treasury.ica_economic_activities.manage"
                        v-model="activity.is_active"
                        @update:model-value="router.patch(activeToggle(activity))"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
