<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import Table from '@/shared/Components/SimpleTable.vue';
import PaginatorLinks from '@/shared/Components/Pagination/LengthAwarePaginatorLinks.vue';
import type { PropertyType } from '@/organization/types/treasury/property-tax-settings/PropertyType';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';

const routePrefix = 'org.treasury.property_tax_settings.property_types';

defineProps<{ propertyTypes: LengthAwarePaginator<PropertyType> }>();
</script>

<template>
    <Layout title="Tipos de Predios">
        <template #actions>
            <ActionButtons enable-create
                @create="router.get(route(routePrefix + '.create'))"
            ></ActionButtons>
        </template>

        <Table :headers="['Id', 'Nombre', 'Código']">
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

        <PaginatorLinks :paginator="propertyTypes"></PaginatorLinks>
    </Layout>
</template>
