<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import { UiAlert, UiEmpty, UiInput } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import PropertyResultCard from '@/office/components/property/PropertyResultCard.vue';
import { useTableState } from '@/office/composables/useTableState';
import { show } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { Property } from '@/office/types/treasury/Property';

const { to_route } = defineProps<{
    properties: LengthAwarePaginator<Property>;
    to_route?: string | null;
    /**
     * "Atrás" when a creation flow asked to pick a property: the property-less
     * Index of that same resource, resolved by the server from `to_route`.
     */
    back_href?: string | null;
    errors?: any;
}>();

const { state } = useTableState();

function open(property: Property) {
    router.get(to_route ? route(to_route, property.id) : show(property));
}
</script>

<template>
    <Layout :title="to_route ? 'Seleccionar Predio' : 'Lista de Predios'">
        <template #actions>
            <ActionButtons :back-href="back_href ?? undefined"></ActionButtons>
        </template>

        <UiAlert v-if="errors?.error" tone="danger" :message="errors.error" dismissible></UiAlert>

        <UiInput
            id="filter-search"
            v-model="state.search"
            type="search"
            icon="search"
            label="Buscar predio"
            placeholder="Matrícula, cédula catastral, propietario o dirección"
            hint="Busca por matrícula inmobiliaria, cédula catastral, nombre del propietario o dirección."
        ></UiInput>

        <div v-if="properties.data.length > 0" class="grid grid-cols-1 gap-gap md:grid-cols-2 lg:grid-cols-3">
            <div v-for="property in properties.data" :key="property.id" class="cursor-pointer" @click="open(property)">
                <PropertyResultCard :property></PropertyResultCard>
            </div>
        </div>

        <UiEmpty v-else title="No hay predios para la búsqueda actual."></UiEmpty>

        <LengthAwarePaginatorLinks :paginator="properties"></LengthAwarePaginatorLinks>

    </Layout>
</template>
