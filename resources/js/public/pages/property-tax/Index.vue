<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/public/layouts/Default.vue';
import ResourceCards from '@/public/components/ResourceCards.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { show } from '@/actions/App/Public/Http/Controllers/Page/PropertyTaxController';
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
        <div class="container px-4 py-5">
            <h2 class="mb-4">Selección de Predio</h2>

            <div id="filters" class="my-3 row">
                <div class="col">
                    <label class="col-form-label-sm" for="filter-search">Buscar Predio:</label>
                    <input class="form-control form-control-sm" type="text" id="filter-search" v-model="filters.search">
                    <div id="searchHelp" class="form-text">Busque por matrícula inmobiliaria, cédula catastral o dirección.</div>
                </div>
            </div>

            <ResourceCards :items="properties.data" empty-message="No se encontraron predios con los criterios de búsqueda.">
                <template #default="{ item: property }">
                    <div class="card h-100 shadow-sm" style="cursor: pointer;" @click="router.get(show(property.id).url)">
                        <div class="card-body">
                            <h6 class="card-title fw-semibold mb-1">
                                {{ property.registration_number ?? 'Sin matrícula' }}
                            </h6>
                            <p class="card-text text-muted small mb-2">
                                {{ property.cadastral_code }}
                            </p>

                            <p v-if="property.latest_record?.address" class="card-text small mb-1">
                                <i class="bi bi-geo-alt me-1"></i>{{ property.latest_record.address }}
                            </p>

                            <div class="d-flex justify-content-between align-items-center mt-2">
                                <span v-if="property.latest_record?.property_type?.name" class="badge bg-secondary-subtle text-secondary-emphasis">
                                    {{ property.latest_record.property_type.name }}
                                </span>
                                <span v-if="property.latest_main_owner?.name" class="text-muted small text-truncate ms-2">
                                    {{ property.latest_main_owner.name }}
                                </span>
                            </div>
                        </div>
                    </div>
                </template>
            </ResourceCards>

            <PaginatorLinks :paginator="properties" class="mt-4" />
        </div>
    </Layout>
</template>
