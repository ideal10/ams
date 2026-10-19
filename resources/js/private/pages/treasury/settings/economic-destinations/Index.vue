<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import RowActions from '@/private/components/tables/RowActions.vue';
import InlineToggle from '@/private/components/status/InlineToggle.vue';
import { create, edit, trashedToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/EconomicDestinationController';
import type { EconomicDestination } from '@/private/types/treasury/settings/EconomicDestination';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

defineProps<{ economicDestinations: LengthAwarePaginator<EconomicDestination> }>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Destinos Económicos">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.economic_destinations.manage')" @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="economicDestinations"
            empty-title="No hay destinos económicos registrados."
            empty-message="Crea un destino económico para clasificar los registros prediales."
        >
            <template #headers>
                <th>Id</th>
                <th>Nombre</th>
                <th>Acciones</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="economicDestination in items" :key="economicDestination.id">
                    <td class="text-center">{{ economicDestination.id }}</td>
                    <td>{{ economicDestination.name }}</td>
                    <RowActions permission="treasury.economic_destinations.manage" @edit="router.get(edit(economicDestination))"></RowActions>
                    <InlineToggle
                        permission="treasury.economic_destinations.manage"
                        invert
                        readonly
                        v-model="economicDestination.is_trashed"
                        @update:model-value="router.patch(trashedToggle(economicDestination))"
                    ></InlineToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
