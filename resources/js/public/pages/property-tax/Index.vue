<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/public/layouts/Default.vue';
import PageContainer from '@/public/components/PageContainer.vue';
import ResourceCards from '@/public/components/ResourceCards.vue';
import PropertyCard from '@/public/components/PropertyCard.vue';
import SearchInput from '@/public/components/SearchInput.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PublicProperty } from '@/public/types/PublicProperty';

const title = 'Búsqueda Predial';

defineProps<{
    properties: LengthAwarePaginator<PublicProperty>,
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
            <h2 class="mb-4">Selección de Predio</h2>

            <div class="mb-4">
                <SearchInput
                    id="filter-search"
                    label="Buscar Predio:"
                    help-text="Busque por matrícula inmobiliaria, cédula catastral o dirección."
                    v-model="filters.search"
                />
            </div>

            <ResourceCards
                :items="properties.data"
                empty-message="No se encontraron predios con los criterios de búsqueda."
            >
                <template #default="{ item: property }">
                    <PropertyCard :property />
                </template>
            </ResourceCards>

            <PaginatorLinks :paginator="properties" class="mt-4" />
        </PageContainer>
    </Layout>
</template>
