<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/organization/Layouts/Default.vue';
import ActionButtons from '@/shared/Components/ActionButtons.vue';
import Table from '@/shared/Components/SimpleTable.vue';
import TrashedToggle from '@/organization/Components/TrashedToggle.vue';
import PaginatorLinks from '@/shared/Components/Pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/Types/Pagination';
import type { Property } from '@/organization/Types/Treasury/Property';

const routePrefix = 'org.treasury.properties';

defineProps<{ properties: LengthAwarePaginator<Property> }>();

const filters = ref({
    search: route().queryParams.search || null,
});
watch(() => filters.value.search, (search) => {
    router.reload({ data: { ...filters.value, search: search, page: null } });
});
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
                    <td class="text-center">{{ property.registration_number ?? 'N/A' }}</td>
                    <td class="text-center">{{ property.cadastral_code }}</td>
                    <td class="text-center">{{ property.latest_main_owner?.order }}</td>
                    <td>{{ property.latest_main_owner?.document_type }} {{ property.latest_main_owner?.document_number }}</td>
                    <td class="text-center">{{ property.latest_main_owner?.name }}</td>
                    <td class="text-center">{{ property.latest_record?.address }}</td>
                    <td class="text-center">{{ property.latest_record?.property_type?.name }}</td>

                    <TrashedToggle
                        v-model="property.is_trashed"
                        @update:model-value="router.patch(route(routePrefix + '.trashed_toggle', property.id))"
                    ></TrashedToggle>
                </tr>
            </template>
        </Table>

        <PaginatorLinks :paginator="properties"></PaginatorLinks>
    </Layout>
</template>
