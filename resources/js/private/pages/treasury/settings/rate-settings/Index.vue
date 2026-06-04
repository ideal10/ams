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
import type { PropertyTaxRateSetting } from '@/private/types/treasury/settings/PropertyTaxRateSetting';
import type { PropertyTaxStatute } from '@/private/types/treasury/settings/PropertyTaxStatute';

const routePrefix = 'private.treasury.property_tax_settings.rate_settings';

const rateTypeLabels: Record<string, string> = {
    property: 'Predial',
    fire_department: 'Bomberos',
    environmental: 'Ambiental',
    street_lighting: 'Alumbrado Público',
};

defineProps<{
    rateSettings: LengthAwarePaginator<PropertyTaxRateSetting & { statute?: PropertyTaxStatute }>;
    statutes: Pick<PropertyTaxStatute, 'id' | 'name'>[];
}>();

const filters = ref({
    year: route().queryParams.year || undefined,
    statute_id: route().queryParams.statute_id || undefined,
});
watch(filters, (filters) => {
    router.reload({ data: { ...filters, page: undefined } });
}, { deep: true });
</script>

<template>
    <Layout title="Tarifas Prediales">
        <template #actions>
            <ActionButtons enable-create disable-go-back
                @create="router.get(route(routePrefix + '.create'))"
            ></ActionButtons>
        </template>

        <PageToolbar id="filters">
            <FilterField id="filter-year" v-model="filters.year" label="Año" type="number"></FilterField>
            <div class="col-12 col-sm-auto">
                <label class="form-label form-label-sm mb-1" for="filter-statute">Estatuto</label>
                <select id="filter-statute" class="form-select form-select-sm" v-model="filters.statute_id">
                    <option :value="undefined">Todos</option>
                    <option v-for="statute in statutes" :key="statute.id" :value="statute.id">{{ statute.name }}</option>
                </select>
            </div>
        </PageToolbar>

        <EmptyState
            v-if="rateSettings.data.length === 0"
            title="No hay tarifas para los filtros actuales."
            message="Ajusta los filtros o crea una nueva tarifa."
        ></EmptyState>

        <Table v-else :headers="['Id', 'Tipo', 'Valor', 'Divisor', 'Vigencia', 'Mes desde', 'Estatuto', 'Acciones', 'Estado']">
            <template #rows>
                <tr v-for="rs in rateSettings.data" :key="rs.id">
                    <td class="text-center">{{ rs.id }}</td>
                    <td>{{ rateTypeLabels[rs.type] ?? rs.type }}</td>
                    <td class="text-end">{{ $print.numbers.float(rs.value) }}</td>
                    <td class="text-end">{{ rs.divisor ?? '—' }}</td>
                    <td class="text-center">{{ rs.applies_from_year }} – {{ rs.applies_to_year ?? '∞' }}</td>
                    <td class="text-center">{{ $print.dates.month(rs.applies_from_month) }}</td>
                    <td>{{ rs.statute?.name ?? '—' }}</td>
                    <td class="text-center">
                        <button class="btn btn-sm btn-outline-secondary" @click="router.get(route(routePrefix + '.edit', rs.id))">
                            Editar
                        </button>
                    </td>
                    <InlineToggle invert
                        v-model="rs.is_trashed"
                        @update:model-value="router.patch(route(routePrefix + '.trashed_toggle', rs.id))"
                    ></InlineToggle>
                </tr>
            </template>
        </Table>

        <PaginatorLinks v-if="rateSettings.data.length > 0" :paginator="rateSettings"></PaginatorLinks>
    </Layout>
</template>
