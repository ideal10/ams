<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/public/layouts/Default.vue';
import Table from '@/shared/components/Table.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PublicProperty } from '@/public/types/PublicProperty';

const routePrefix = 'public.property-tax';
const title = 'Búsqueda Predial';

defineProps<{
    properties: LengthAwarePaginator<PublicProperty>,
}>();

const filters = ref({
    search: route().queryParams.search || null,
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: null } });
}, { deep: true });
</script>

<template>
    <Layout :title>
        <div class="container px-4 py-5">
            <h2 class="mb-4">
                Selección de Predio
            </h2>

            <div id="filters" class="my-3 row">
                <div class="col">
                    <label class="col-form-label-sm" for="filter-search">Buscar Predio:</label>
                    <input class="form-control form-control-sm" type="text" id="filter-search" v-model="filters.search">
                    <div id="searchHelp" class="form-text">Busque por matrícula inmobiliaria, cédula catastral o dirección.</div>
                </div>
            </div>

            <Table :headers="['Matrícula Inmobiliaria', 'Cédula Catastral', 'Dirección', 'Orden', 'Propietario', 'Tipo de Predio']">
                <template #rows>
                    <tr v-for="property in properties.data" :key="`property-${property.id}`" @dblclick="router.get(route(routePrefix + '.show', property.id))">
                        <td>{{ property.registration_number ?? '...' }}</td>
                        <td>{{ property.cadastral_code }}</td>
                        <td>{{ property.latest_record?.address }}</td>
                        <td class="text-center">{{ property.latest_main_owner?.order }}</td>
                        <td>{{ property.latest_main_owner?.identification_number }} - {{ property.latest_main_owner?.name }}</td>
                        <td class="text-center">{{ property.latest_record?.property_type?.name }}</td>
                    </tr>
                </template>
            </Table>

            <PaginatorLinks :paginator="properties"></PaginatorLinks>
        </div>
    </Layout>
</template>
