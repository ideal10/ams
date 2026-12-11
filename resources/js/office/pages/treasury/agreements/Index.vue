<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { computed, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiButton, UiSelect, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import ResourceFilters from '@/office/components/tables/ResourceFilters.vue';
import FilterField from '@/office/components/filters/FilterField.vue';
import { useTableState } from '@/office/composables/useTableState';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { formatDate, formatMainOwner, formatYears } from '@/office/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAgreement } from '@/office/types/treasury/PropertyTaxAgreement';
import { create, exportMethod as exportAgreements, show } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AgreementController';
import PropertyPickerModal from '@/office/components/property/PropertyPickerModal.vue';

defineProps<{
    agreements: LengthAwarePaginator<PropertyTaxAgreement>;
}>();

const { state } = useTableState({ status: undefined, from: undefined, to: undefined });

const exportUrl = computed(() => exportAgreements({
    query: { search: state.value.search, status: state.value.status, from: state.value.from, to: state.value.to },
}).url);

const pickingProperty = ref(false);

const { can } = usePermissions();

const statusOptions = [
    { value: '', label: 'Todos' },
    { value: 'active', label: 'Vigente' },
    { value: 'paid', label: 'Pagado' },
    { value: 'annulled', label: 'Anulado' },
];

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#', fit: true },
    { key: 'agreed_at', label: 'Fecha del Acuerdo', format: (value) => formatDate(value) },
    { key: 'cadastral_code', label: 'Código Catastro', format: (_, row) => row.property?.cadastral_code ?? '—' },
    { key: 'owner', label: 'Contribuyente', format: (_, row) => formatMainOwner(row.property?.latest_main_owner) },
    { key: 'address', label: 'Dirección', format: (_, row) => row.property?.latest_record?.address ?? '—' },
    { key: 'years', label: 'Vigencias', nowrap: true, format: (value) => formatYears(value) },
    { key: 'total_amount', label: 'Valor total', align: 'right', format: (value) => formatCurrency(value) },
    {
        key: 'installments_count',
        label: 'Cuotas pagadas',
        align: 'right',
        format: (_, row) => `${row.paid_installments_count ?? 0} / ${row.installments_count ?? 0}`,
    },
    { key: 'paid_amount', label: 'Abonado', align: 'right', format: (value) => formatCurrency(Number(value ?? 0)) },
    {
        key: 'balance',
        label: 'Saldo',
        align: 'right',
        format: (_, row) => formatCurrency(Number(row.total_amount) - Number(row.paid_amount ?? 0)),
    },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: '', fit: true },
];

function openAgreement(row: PropertyTaxAgreement): void {
    if (row.property) {
        router.get(show({ property: row.property, agreement: row }).url);
    }
}
</script>

<template>
    <Layout title="Acuerdos de Pago">
        <template #actions>
            <ActionButtons
                :enable-create="can('treasury.agreements.create')"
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
            <UiSelect
                id="filter-status"
                label="Estado"
                class="w-full sm:w-40"
                :options="statusOptions"
                :model-value="state.status ?? ''"
                @update:model-value="state.status = $event === '' ? undefined : String($event)"
            ></UiSelect>
            <FilterField id="filter-from" v-model="state.from" label="Desde" type="date"></FilterField>
            <FilterField id="filter-to" v-model="state.to" label="Hasta" type="date"></FilterField>
            <UiButton v-if="can('treasury.agreements.download')" as="a" :href="exportUrl" icon="excel" label="Exportar Excel"></UiButton>
        </ResourceFilters>

        <UiTable
            fill
            openable
            :columns="columns"
            :rows="agreements.data"
            :row-tone="(agreement) => (agreement.annulled_at ? 'neutral' : undefined)"
            empty="Sin acuerdos de pago registrados."
            @open="openAgreement"
        >
            <template #cell-status="{ row }">
                <StatusBadge
                    :label="row.annulled_at ? 'Anulado' : (row.paid_at ? 'Pagado' : 'Vigente')"
                    :variant="row.annulled_at ? 'secondary' : (row.paid_at ? 'primary' : 'success')"
                ></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <UiButton v-if="row.property" size="sm" label="Ver" @click="openAgreement(row)"></UiButton>
            </template>
        </UiTable>

        <PaginatorLinks :paginator="agreements"></PaginatorLinks>
    </Layout>
</template>
