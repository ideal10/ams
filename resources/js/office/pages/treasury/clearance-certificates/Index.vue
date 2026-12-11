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
import { formatDate, formatMainOwner } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxClearanceCertificate } from '@/office/types/treasury/PropertyTaxClearanceCertificate';
import type { Property } from '@/office/types/treasury/Property';
import { create, show, download } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ClearanceCertificateController';
import PropertyPickerModal from '@/office/components/property/PropertyPickerModal.vue';

type ClearanceCertificateWithProperty = PropertyTaxClearanceCertificate & { property?: Property };

defineProps<{
    clearanceCertificates: LengthAwarePaginator<ClearanceCertificateWithProperty>;
}>();

const { state } = useTableState();

const pickingProperty = ref(false);

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#', fit: true },
    { key: 'created_at', label: 'Fecha de Elaboración', format: (value) => formatDate(value) },
    { key: 'cadastral_code', label: 'Código Catastro', format: (_, row) => row.property?.cadastral_code ?? '—' },
    { key: 'owner', label: 'Contribuyente', format: (_, row) => formatMainOwner(row.property?.latest_main_owner) },
    { key: 'address', label: 'Dirección', format: (_, row) => row.property?.latest_record?.address ?? '—' },
    { key: 'purpose', label: 'Propósito', format: (value) => value ?? '—' },
    { key: 'valid_until', label: 'Válido Hasta', format: (value) => formatDate(value) },
    { key: 'cash_receipt', label: 'Recibo de Caja', format: () => '—' },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: 'Acción', fit: true },
];

function openCertificate(row: ClearanceCertificateWithProperty): void {
    if (row.property) {
        router.get(show({ property: row.property, clearance_certificate: row }).url);
    }
}
</script>

<template>
    <Layout title="Paz y Salvos">
        <template #actions>
            <ActionButtons
                :enable-create="can('treasury.clearance_certificates.create')"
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
            :rows="clearanceCertificates.data"
            @open="openCertificate"
        >
            <template #empty>
                Sin paz y salvos generados. Genera un paz y salvo desde el detalle de un predio.
            </template>
            <template #cell-status="{ row }">
                <StatusBadge
                    :label="row.annulled_at ? 'Anulado' : 'Activo'"
                    :variant="row.annulled_at ? 'secondary' : 'primary'"
                ></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <div v-if="row.property" class="flex justify-end gap-1">
                    <UiButton size="sm" label="Ver" @click="openCertificate(row)"></UiButton>
                    <UiButton size="sm" as="a" :href="download({ property: row.property, clearance_certificate: row }).url" label="PDF"></UiButton>
                </div>
            </template>
        </UiTable>

        <PaginatorLinks :paginator="clearanceCertificates"></PaginatorLinks>
    </Layout>
</template>
