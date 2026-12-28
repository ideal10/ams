<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { computed } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiSelect, UiStatusToggle, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import ActionButton from '@/office/components/actions/ActionButton.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import { create, edit, destroy, activeToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ConceptController';
import { formatFloat } from '@/office/formatting';
import { buildRatePeriodDetail, rateSettingTypeLabels } from '@/office/formatting/propertyTaxModifiers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxConcept } from '@/office/types/treasury/settings/PropertyTaxConcept';
import type { PropertyTaxStatute } from '@/office/types/treasury/settings/PropertyTaxStatute';

const props = defineProps<{
    concepts: LengthAwarePaginator<PropertyTaxConcept & { statute?: PropertyTaxStatute }>;
    statutes: Pick<PropertyTaxStatute, 'id' | 'name'>[];
}>();

const { state } = useTableState({ year: undefined, statute_id: undefined });

const { can } = usePermissions();

const statuteOptions = computed(() => [
    { value: '', label: 'Todos' },
    ...props.statutes.map((statute) => ({ value: statute.id as number, label: statute.name })),
]);

type ConceptRow = PropertyTaxConcept & { statute?: PropertyTaxStatute };

const columns: UiColumn[] = [
    { key: 'id', label: 'Id', align: 'center', fit: true },
    { key: 'type', label: 'Tipo', format: (value) => rateSettingTypeLabels[value] ?? value },
    { key: 'value', label: 'Valor', align: 'right', format: (_, row) => formatFloat(row.rates?.[0]?.value ?? 0) },
    { key: 'divisor', label: 'Divisor', align: 'right', format: (_, row) => String(row.rates?.[0]?.divisor ?? '—') },
    { key: 'rates_count', label: 'Tarifas', align: 'center', format: (_, row) => String(row.rates?.length ?? 0) },
    { key: 'period', label: 'Vigencia (opcional)', align: 'center', format: (_, row) => (row.rates?.[0] ? buildRatePeriodDetail(row.rates[0]) : '—') },
    { key: 'statute', label: 'Estatuto', format: (_, row) => row.statute?.name ?? '—' },
    { key: 'actions', label: 'Acciones', fit: true },
    { key: 'is_active', label: 'Estado', fit: true },
];

function openConcept(concept: ConceptRow): void {
    if (can('treasury.concepts.manage')) {
        router.get(edit(concept));
    }
}
</script>

<template>
    <Layout title="Tarifas Prediales">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.concepts.manage')" @create="router.get(create())"></ActionButtons>
        </template>

        <ResourceFilters>
            <FilterField id="filter-year" v-model="state.year" label="Año" type="number"></FilterField>
            <UiSelect
                id="filter-statute"
                :model-value="state.statute_id ?? ''"
                label="Estatuto"
                class="w-full sm:w-56"
                :options="statuteOptions"
                @update:model-value="state.statute_id = $event === '' ? undefined : Number($event)"
            ></UiSelect>
        </ResourceFilters>

        <UiTable
            fill
            openable
            :columns="columns"
            :rows="concepts.data"
            empty="No hay tarifas para los filtros actuales. Ajusta los filtros o crea una nueva tarifa."
            @open="openConcept"
        >
            <template #cell-actions="{ row }">
                <div class="flex items-center gap-1">
                    <ActionButton v-if="can('treasury.concepts.manage')" label="Editar" @click="router.get(edit(row))"></ActionButton>
                    <ConfirmAction
                        permission="treasury.concepts.manage"
                        label="Eliminar"
                        message="¿Eliminar este concepto?"
                        @confirm="router.delete(destroy(row))"
                    ></ConfirmAction>
                </div>
            </template>
            <template #cell-is_active="{ row }">
                <UiStatusToggle
                    v-model="row.is_active"
                    :disabled="!can('treasury.concepts.manage')"
                    @update:model-value="router.patch(activeToggle(row))"
                ></UiStatusToggle>
            </template>
        </UiTable>

        <PaginatorLinks :paginator="concepts"></PaginatorLinks>
    </Layout>
</template>
