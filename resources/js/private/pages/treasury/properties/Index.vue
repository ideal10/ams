<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import InlineToggle from '@/private/components/status/InlineToggle.vue';
import { useTableState } from '@/private/composables/useTableState';
import { index, show, trashedToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { Property } from '@/private/types/treasury/Property';
import Alert from '@/shared/components/Alert.vue';

const { to_route } = defineProps<{
    properties: LengthAwarePaginator<Property>;
    to_route?: string | null;
    errors?: any;
}>();

const { state } = useTableState();
</script>

<template>
    <Layout :title="to_route ? 'Seleccionar Predio' : 'Lista de Predios'">
        <template #actions>
            <ActionButtons
                :disable-go-back="!to_route"
                enable-search
                @search="router.get(index())"
            ></ActionButtons>
        </template>

        <Alert v-if="errors?.error" :message="errors.error" type="danger" dismissable></Alert>

        <ResourceFilters>
            <FilterField id="filter-search" v-model="state.search" label="Buscar" type="search"></FilterField>
        </ResourceFilters>

        <ResourceTable
            :paginator="properties"
            empty-title="No hay predios para la búsqueda actual."
            empty-message="Ajusta la búsqueda para ver otros registros prediales."
        >
            <template #headers>
                <th>Id</th>
                <th>Matrícula Inmobiliaria</th>
                <th>Cédula Catastral</th>
                <th>Orden</th>
                <th>Documento Propietario</th>
                <th>Nombre Propietario</th>
                <th>Dirección</th>
                <th>Tipo de predio</th>
                <th>Estado</th>
            </template>
            <template #rows="{ items }">
                <tr
                    v-for="property in items"
                    :key="property.id"
                    class="cursor-pointer"
                    @dblclick="router.get(to_route ? route(to_route, property.id) : show(property))"
                >
                    <td class="text-center">{{ property.id }}</td>
                    <td>{{ property.registration_number ?? 'N/A' }}</td>
                    <td>{{ property.cadastral_code }}</td>
                    <td class="text-center">{{ property.latest_main_owner?.order }}</td>
                    <td>{{ property.latest_main_owner?.document_type }} {{ property.latest_main_owner?.document_number }}</td>
                    <td>{{ property.latest_main_owner?.name }}</td>
                    <td>{{ property.latest_record?.address }}</td>
                    <td class="text-center">{{ property.latest_record?.property_type?.name }}</td>
                    <InlineToggle
                        invert
                        readonly
                        v-model="property.is_trashed"
                        @update:model-value="router.patch(trashedToggle(property))"
                    ></InlineToggle>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
