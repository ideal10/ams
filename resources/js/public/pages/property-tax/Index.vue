<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/public/layouts/Default.vue';
import PageContainer from '@/public/components/PageContainer.vue';
import ResourceCards from '@/public/components/ResourceCards.vue';
import PropertyCard from '@/public/components/PropertyCard.vue';
import SearchInput from '@/public/components/SearchInput.vue';
import PublicPaginator from '@/public/components/PublicPaginator.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PublicProperty } from '@/public/types/PublicProperty';

const title = 'Búsqueda Predial';

defineProps<{
    properties: LengthAwarePaginator<PublicProperty> | null,
}>();

const params = new URLSearchParams(window.location.search);

const filters = ref({
    search: params.get('search') ?? null,
});

watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: null } });
}, { deep: true });
</script>

<template>
    <Layout :title>
        <PageContainer>
            <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-4">
                <div>
                    <span class="kicker">Impuesto Predial</span>
                    <h1 class="heading-section mb-2">Consulta tu predio</h1>
                    <p class="lead-pub mb-0">
                        Encuentra tu predio para revisar avalúos, propietarios y periodos pendientes.
                    </p>
                </div>
                <span class="badge-emerald d-none d-md-inline-flex">
                    <span class="dot"></span>
                    Búsqueda pública
                </span>
            </div>

            <div class="card-pub mb-4">
                <SearchInput
                    id="filter-search"
                    label="Buscar predio"
                    help-text="Busca por matrícula inmobiliaria, cédula catastral o dirección."
                    icon="search"
                    large
                    v-model="filters.search"
                />
            </div>

            <template v-if="properties !== null">
                <ResourceCards
                    :items="properties.data"
                    empty-message="No encontramos predios con esa búsqueda. Intenta con otros datos."
                >
                    <template #default="{ item: property }">
                        <PropertyCard :property />
                    </template>
                </ResourceCards>

                <PublicPaginator :paginator="properties" class="mt-4" />
            </template>

            <p class="text-muted-pub small text-center mt-3 mb-0">
                <i class="bi bi-info-circle me-1"></i>
                Haz clic sobre un predio para ver su detalle.
            </p>
        </PageContainer>
    </Layout>
</template>
