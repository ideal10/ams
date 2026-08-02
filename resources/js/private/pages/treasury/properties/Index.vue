<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import PropertyResultCard from '@/private/components/property/PropertyResultCard.vue';
import { useTableState } from '@/private/composables/useTableState';
import { index, show } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { Property } from '@/private/types/treasury/Property';
import Alert from '@/shared/components/Alert.vue';

const { to_route } = defineProps<{
    properties: LengthAwarePaginator<Property>;
    to_route?: string | null;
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
            <ActionButtons
                :disable-go-back="!to_route"
                enable-search
                @search="router.get(index())"
            ></ActionButtons>
        </template>

        <Alert v-if="errors?.error" :message="errors.error" type="danger" dismissable></Alert>

        <div class="card-pub mb-3">
            <label class="field-label" for="filter-search">Buscar predio</label>
            <div class="position-relative">
                <i
                    class="bi bi-search"
                    style="position: absolute; left: 0.7rem; top: 50%; transform: translateY(-50%); color: var(--priv-slate-400);"
                ></i>
                <input
                    id="filter-search"
                    v-model="state.search"
                    type="search"
                    class="form-control"
                    style="padding-left: 2rem;"
                    placeholder="Matrícula, cédula catastral, propietario o dirección"
                >
            </div>
            <div class="form-text" style="font-size: 0.75rem;">
                Busca por matrícula inmobiliaria, cédula catastral, nombre del propietario o dirección.
            </div>
        </div>

        <div v-if="properties.data.length > 0" class="row row-cols-1 row-cols-md-2 row-cols-lg-3 g-3">
            <div v-for="property in properties.data" :key="property.id" class="col" @dblclick="open(property)">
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

        <p v-if="properties.data.length > 0" class="text-muted-priv small text-center mt-2 mb-0">
            <i class="bi bi-info-circle me-1"></i>
            Haz doble clic sobre un predio para ver su detalle.
        </p>
    </Layout>
</template>
