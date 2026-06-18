<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import EmptyState from '@/private/components/EmptyState.vue';
import FilterField from '@/private/components/FilterField.vue';
import InlineToggle from '@/private/components/InlineToggle.vue';
import PageToolbar from '@/private/components/PageToolbar.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { Property } from '@/private/types/treasury/Property';

const routePrefix = 'private.treasury.properties';

defineProps<{
    properties: LengthAwarePaginator<Property>,
    to_route?: string | null
}>();

const filters = ref({
    search: route().queryParams.search || null,
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: null } });
}, { deep: true });
</script>

<template>
    <Layout :title="to_route ? 'Seleccionar Predio' : 'Lista de Predios'">
        <template #actions>
            <ActionButtons :disable-go-back="!to_route"></ActionButtons>
        </template>

        <PageToolbar id="filters">
            <FilterField id="filter-search" v-model="filters.search" label="Buscar" type="search"></FilterField>
        </PageToolbar>

        <EmptyState
            v-if="properties.data.length === 0"
            title="No hay predios para la búsqueda actual."
            message="Ajusta la búsqueda para ver otros registros prediales."
        ></EmptyState>

        <Table v-else :headers="['Id', 'Matrícula Inmobiliaria', 'Cédula Catastral', 'Orden', 'Documento Propietario', 'Nombre Propietario', 'Dirección', 'Tipo de predio', 'Estado']">
            <template #rows>
                <tr v-for="property in properties.data" :key="property.id" @dblclick="router.get(route(to_route ?? (routePrefix + '.show'), property.id))">
                    <td class="text-center">{{ property.id }}</td>
                    <td>{{ property.registration_number ?? 'N/A' }}</td>
                    <td>{{ property.cadastral_code }}</td>
                    <td class="text-center">{{ property.latest_main_owner?.order }}</td>
                    <td>{{ property.latest_main_owner?.document_type }} {{ property.latest_main_owner?.document_number }}</td>
                    <td>{{ property.latest_main_owner?.name }}</td>
                    <td>{{ property.latest_record?.address }}</td>
                    <td class="text-center">{{ property.latest_record?.property_type?.name }}</td>

                    <InlineToggle invert readonly
                        v-model="property.is_trashed"
                        @update:model-value="router.patch(route(routePrefix + '.trashed_toggle', property.id))"
                    ></InlineToggle>
                </tr>
            </template>
        </Table>

        <PaginatorLinks v-if="properties.data.length > 0" :paginator="properties"></PaginatorLinks>
    </Layout>
</template>
