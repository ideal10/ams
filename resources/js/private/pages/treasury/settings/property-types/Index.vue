<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import RowActions from '@/private/components/tables/RowActions.vue';
import ActiveToggle from '@/private/components/status/ActiveToggle.vue';
import { create, edit, activeToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTypeController';
import type { PropertyType } from '@/private/types/treasury/settings/PropertyType';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

defineProps<{ propertyTypes: LengthAwarePaginator<PropertyType> }>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Tipos de Predios">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.property_types.manage')" @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="propertyTypes"
            empty-title="No hay tipos de predio registrados."
            empty-message="Crea un tipo de predio para clasificar los registros prediales."
        >
            <template #headers>
                <th>Id</th>
                <th>Nombre</th>
                <th>Código</th>
                <th>Acciones</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="propertyType in items" :key="propertyType.id">
                    <td class="text-center">{{ propertyType.id }}</td>
                    <td>{{ propertyType.name }}</td>
                    <td class="text-center">{{ propertyType.code }}</td>
                    <RowActions permission="treasury.property_types.manage" @edit="router.get(edit(propertyType))"></RowActions>
                    <ActiveToggle
                        permission="treasury.property_types.manage"
                        v-model="propertyType.is_active"
                        @update:model-value="router.patch(activeToggle(propertyType))"
                    ></ActiveToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
