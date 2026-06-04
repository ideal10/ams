<script setup lang="ts">
import { ref, watch } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import Table from '@/shared/components/Table.vue';
import EmptyState from '@/private/components/EmptyState.vue';
import FilterField from '@/private/components/FilterField.vue';
import InlineToggle from '@/private/components/InlineToggle.vue';
import PageToolbar from '@/private/components/PageToolbar.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';

const routePrefix = 'private.treasury.property_tax_settings.statutes';

defineProps<{ statutes: LengthAwarePaginator<PropertyTaxStatute> }>();

const filters = ref({
    year: route().queryParams.year || undefined,
});
watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: undefined } });
}, { deep: true });
</script>

<template>
    <Layout title="Estatutos Prediales">
        <template #actions>
            <ActionButtons enable-create disable-go-back
                @create="router.get(route(routePrefix + '.create'))"
            ></ActionButtons>
        </template>

        <PageToolbar id="filters">
            <FilterField id="filter-year" v-model="filters.year" label="Año" type="number"></FilterField>
        </PageToolbar>

        <EmptyState
            v-if="statutes.data.length === 0"
            title="No hay estatutos para los filtros actuales."
            message="Ajusta los filtros o crea un nuevo estatuto."
        ></EmptyState>

        <Table v-else :headers="['Id', 'Nombre', 'Vigencia Inicial', 'Vigencia Final', 'Inicio Interés', 'Descuento Incentivo', 'Acciones', 'Estado']">
            <template #rows>
                <tr v-for="statute in statutes.data" :key="statute.id">
                    <td class="text-center">{{ statute.id }}</td>
                    <td>{{ statute.name }}</td>
                    <td class="text-center">{{ statute.applies_from_year ?? '—' }}</td>
                    <td class="text-center">{{ statute.applies_to_year ?? '—' }}</td>
                    <td class="text-center">
                        {{ statute.interest_start_year ?? '—' }}
                        <span v-if="statute.interest_start_month"> / {{ $print.dates.month(statute.interest_start_month) }}</span>
                    </td>
                    <td class="text-center">
                        <span :class="statute.has_incentive_discount_on_debt ? 'text-success' : 'text-danger'">
                            {{ statute.has_incentive_discount_on_debt ? 'Sí' : 'No' }}
                        </span>
                    </td>
                    <td class="text-center">
                        <button class="btn btn-sm btn-outline-secondary" @click="router.get(route(routePrefix + '.edit', statute.id))">
                            Editar
                        </button>
                    </td>
                    <InlineToggle invert
                        v-model="statute.is_trashed"
                        @update:model-value="router.patch(route(routePrefix + '.trashed_toggle', statute.id))"
                    ></InlineToggle>
                </tr>
            </template>
        </Table>

        <PaginatorLinks v-if="statutes.data.length > 0" :paginator="statutes"></PaginatorLinks>
    </Layout>
</template>
