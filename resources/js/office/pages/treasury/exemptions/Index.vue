<script setup lang="ts">
import { ref } from 'vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { formatDate, formatCurrency, formatMainOwner, formatYears } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import { exemptionKindLabels, type PropertyTaxExemption, type PropertyTaxExemptionKind } from '@/office/types/treasury/PropertyTaxExemption';
import { create, show, download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ExemptionController';
import PropertyPickerModal from '@/office/components/property/PropertyPickerModal.vue';

defineProps<{
    exemptions: LengthAwarePaginator<PropertyTaxExemption>;
}>();

const { state } = useTableState();

const pickingProperty = ref(false);

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#', fit: true },
    { key: 'kind', label: 'Tipo', format: (value) => exemptionKindLabels[value as PropertyTaxExemptionKind] },
    { key: 'created_at', label: 'Registrada', format: (value) => formatDate(value) },
    { key: 'cadastral_code', label: 'Código Catastro', format: (_, row) => row.property?.cadastral_code ?? '—' },
    { key: 'owner', label: 'Contribuyente', format: (_, row) => formatMainOwner(row.property?.latest_main_owner) },
    { key: 'address', label: 'Dirección', format: (_, row) => row.property?.latest_record?.address ?? '—' },
    { key: 'years', label: 'Vigencias', nowrap: true, format: (value) => formatYears(value) },
    { key: 'amount', label: 'Monto', align: 'right', format: (value) => formatCurrency(value) },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: '', fit: true },
];

function openExemption(row: PropertyTaxExemption): void {
    if (row.property) {
        router.get(show({ property: row.property, exemption: row }).url);
    }
}
</script>

<template>
    <Layout title="Exoneraciones y Exentos">
        <template #actions>
            <ActionButtons
                :enable-create="can('treasury.exemptions.create')"
                @create="pickingProperty = true"
            ></ActionButtons>
            <PropertyPickerModal v-model="pickingProperty" :target-url="(property) => create(property.id).url"></PropertyPickerModal>
        </template>

        <ResourceFilters>
            <FilterField
                id="filter-search"
                v-model="state.search"
                label="Buscar"
                type="search"
                placeholder="Consecutivo, código catastral, contribuyente, documento o dirección"
            ></FilterField>
        </ResourceFilters>

        <UiTable
            fill
            openable
            :columns="columns"
            :rows="exemptions.data"
            empty="Sin exoneraciones ni exentos registrados."
            @open="openExemption"
        >
            <template #cell-status="{ row }">
                <StatusBadge
                    :label="row.annulled_at ? 'Anulado' : 'Activo'"
                    :variant="row.annulled_at ? 'secondary' : 'primary'"
                ></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <div v-if="row.property" class="flex justify-end gap-1">
                    <UiButton size="sm" label="Ver" @click="openExemption(row)"></UiButton>
                    <UiButton size="sm" as="a" :href="download({ property: row.property, exemption: row }).url" label="PDF"></UiButton>
                </div>
            </template>
        </UiTable>

        <PaginatorLinks :paginator="exemptions"></PaginatorLinks>
    </Layout>
</template>
