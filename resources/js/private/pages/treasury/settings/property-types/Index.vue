<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import EmptyState from '@/private/components/EmptyState.vue';
import InlineToggle from '@/private/components/InlineToggle.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { PropertyType } from '@/private/types/treasury/settings/PropertyType';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

const routePrefix = 'private.treasury.property_tax_settings.property_types';

defineProps<{ propertyTypes: LengthAwarePaginator<PropertyType> }>();
</script>

<template>
    <Layout title="Tipos de Predios">
        <template #actions>
            <ActionButtons enable-create
                @create="router.get(route(routePrefix + '.create'))"
            ></ActionButtons>
        </template>

        <EmptyState
            v-if="propertyTypes.data.length === 0"
            title="No hay tipos de predio registrados."
            message="Crea un tipo de predio para clasificar los registros prediales."
        ></EmptyState>

        <Table v-else :headers="['Id', 'Nombre', 'Código']">
            <template #rows>
                <tr v-for="propertyType in propertyTypes.data" :key="propertyType.id">
                    <td class="text-center">{{ propertyType.id }}</td>
                    <td>{{ propertyType.name }}</td>
                    <td class="text-center">{{ propertyType.code }}</td>

                    <InlineToggle
                        v-model="propertyType.is_trashed"
                        @update:model-value="router.patch(route(routePrefix + '.trashed_toggle', propertyType.id))"
                    ></InlineToggle>
                </tr>
            </template>
        </Table>

        <PaginatorLinks v-if="propertyTypes.data.length > 0" :paginator="propertyTypes"></PaginatorLinks>
    </Layout>
</template>
