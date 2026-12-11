<script setup lang="ts">
import { ref } from 'vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { UiButton, UiEmpty, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { useTableState } from '@/office/composables/useTableState';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { formatDate, formatCurrency, formatMainOwner, formatYears } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PersuasiveInvoice } from '@/office/types/treasury/PersuasiveInvoice';
import { create, show, download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceController';
import PropertyPickerModal from '@/office/components/property/PropertyPickerModal.vue';

defineProps<{
    persuasiveInvoices: LengthAwarePaginator<PersuasiveInvoice>;
    /** Whether the tenant generates persuasive invoices one property at a time. */
    manual_generation_enabled: boolean;
}>();

const { state } = useTableState();

const pickingProperty = ref(false);

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'created_at', label: 'Fecha de Elaboración', format: (value: string) => formatDate(value) },
    { key: 'cadastral_code', label: 'Código Catastro' },
    { key: 'owner', label: 'Contribuyente' },
    { key: 'address', label: 'Dirección' },
    { key: 'years', label: 'Vigencias', nowrap: true },
    { key: 'amount', label: 'Valor', format: (value: number) => formatCurrency(value) },
    { key: 'state', label: 'Estado' },
    { key: 'actions', label: '', align: 'right', fit: true },
];
</script>

<template>
    <Layout title="Facturas Persuasivas">
        <template #actions>
            <ActionButtons
                :enable-create="manual_generation_enabled && can('treasury.persuasive_invoices.create')"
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

        <UiEmpty v-if="persuasiveInvoices.data.length === 0" title="Sin facturas persuasivas registradas." text="Ajusta los filtros o crea un nuevo registro."></UiEmpty>

        <template v-else>
            <UiTable :columns="columns" :rows="persuasiveInvoices.data">
                <template #cell-cadastral_code="{ row }">{{ row.property?.cadastral_code ?? '—' }}</template>
                <template #cell-owner="{ row }">{{ formatMainOwner(row.property?.latest_main_owner) }}</template>
                <template #cell-address="{ row }">{{ row.property?.latest_record?.address ?? '—' }}</template>
                <template #cell-years="{ row }"><span class="text-note text-muted">{{ formatYears(row.years) }}</span></template>
                <template #cell-state="{ row }">
                    <StatusBadge
                        :label="row.annulled_at ? 'Anulada' : 'Activa'"
                        :variant="row.annulled_at ? 'secondary' : 'primary'"
                    ></StatusBadge>
                </template>
                <template #cell-actions="{ row }">
                    <div v-if="row.property" class="flex justify-end gap-1">
                        <UiButton size="sm" label="Ver" :href="show({ property: row.property, persuasive_invoice: row }).url"></UiButton>
                        <UiButton size="sm" variant="primary" as="a" label="PDF" :href="download({ property: row.property, persuasive_invoice: row }).url"></UiButton>
                    </div>
                </template>
            </UiTable>

            <PaginatorLinks :paginator="persuasiveInvoices"></PaginatorLinks>
        </template>
    </Layout>
</template>
