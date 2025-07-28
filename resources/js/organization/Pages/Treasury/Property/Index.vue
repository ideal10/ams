<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import Table from '@/shared/Components/SimpleTable.vue';
import InlineToggle from '@/organization/Components/InlineToggle.vue';
import PaginatorLinks from '@/shared/Components/Pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';
import type { Property } from '@/organization/Types/Treasury/Property';

const routePrefix = 'org.treasury.properties';

defineProps<{ properties: LengthAwarePaginator<Property> }>();

const filters = ref({
    search: route().queryParams.search || null,
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: null } });
}, { deep: true });
</script>

<template>
    <Layout title="Predios">
        <template #actions>
            <ActionButtons enable-create disable-go-back
                @create="router.get(route(routePrefix + '.create'))"
            ></ActionButtons>
        </template>

        <div id="filters" class="m-3 row">
            <div class="col">
                <label class="col-form-label-sm" for="filter-search">Buscar</label>
                <input class="form-control form-control-sm" type="text" id="filter-search" v-model="filters.search">
            </div>
        </div>

        <Table :headers="['Id', 'Matricula Inmobiliaria', 'Cédula Catastral', 'Orden', 'Documento Propietario', 'Nombre Propietario', 'Dirección', 'Tipo de predio', 'Estado']">
            <template #rows>
                <tr v-for="property in properties.data" :key="property.id" @dblclick="router.get(route(routePrefix + '.show', property.id))">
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

        <PaginatorLinks :paginator="properties"></PaginatorLinks>
    </Layout>
</template>
