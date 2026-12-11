<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import PropertyResultCard from '@/office/components/property/PropertyResultCard.vue';
import { useTableState } from '@/office/composables/useTableState';
import { show } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { Property } from '@/office/types/treasury/Property';
import Alert from '@/shared/components/Alert.vue';

const { to_route } = defineProps<{
    properties: LengthAwarePaginator<Property>;
    to_route?: string | null;
    errors?: any;
}>();

const { state } = useTableState();

/**
 * When a creation flow asked to pick a property (`to_route=office.treasury.properties.invoices.create`),
 * "Atrás" returns to the property-less Index of that same resource (`office.treasury.invoices.index`).
 */
function indexRouteFor(target: string): string | undefined {
    const name = target.replace(/\.properties\./, '.').replace(/\.[^.]+$/, '.index');

    return route().has(name) ? name : undefined;
}

const backHref = to_route ? (indexRouteFor(to_route) ? route(indexRouteFor(to_route)!) : undefined) : undefined;

function open(property: Property) {
    router.get(to_route ? route(to_route, property.id) : show(property));
}
</script>

<template>
    <Layout :title="to_route ? 'Seleccionar Predio' : 'Lista de Predios'">
        <template #actions>
            <ActionButtons :back-href="backHref"></ActionButtons>
        </template>

        <Alert v-if="errors?.error" :message="errors.error" type="danger" dismissable></Alert>

        <div class="card-pub mb-3">
            <label class="field-label" for="filter-search">Buscar predio</label>
            <div class="priv-search-wrap">
                <i class="bi bi-search priv-search-icon"></i>
                <input
                    id="filter-search"
                    v-model="state.search"
                    type="search"
                    class="form-control"
                    placeholder="Matrícula, cédula catastral, propietario o dirección"
                >
            </div>
            <div class="form-text small">
                Busca por matrícula inmobiliaria, cédula catastral, nombre del propietario o dirección.
            </div>
        </div>

        <div v-if="properties.data.length > 0" class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
            <div v-for="property in properties.data" :key="property.id" class="col" @click="open(property)">
                <PropertyResultCard :property></PropertyResultCard>
            </div>
        </div>

        <div v-else class="text-center py-5 text-muted-priv">
            <i class="bi bi-inbox fs-3 d-block mb-2"></i>
            <p class="mb-0">No hay predios para la búsqueda actual.</p>
        </div>

        <div class="pagination-priv mt-3">
            <LengthAwarePaginatorLinks :paginator="properties"></LengthAwarePaginatorLinks>
        </div>

    </Layout>
</template>
