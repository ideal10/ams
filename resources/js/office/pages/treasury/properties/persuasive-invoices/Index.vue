<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton, UiEmpty, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { create, show, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceController';
import { formatCurrency, formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PersuasiveInvoice } from '@/office/types/treasury/PersuasiveInvoice';
import type { Property } from '@/office/types/treasury/Property';
import persuasiveInvoicesRoutes from '@/routes/office/treasury/persuasive_invoices';
import propertiesRoutes from '@/routes/office/treasury/properties';

const { property, persuasiveInvoices, manual_generation_enabled } = defineProps<{
    property: Property;
    persuasiveInvoices: LengthAwarePaginator<PersuasiveInvoice>;
    /** Whether the tenant generates persuasive invoices one property at a time. */
    manual_generation_enabled: boolean;
}>();

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'years', label: 'Vigencias', format: (value: number[] | undefined) => value?.join(', ') ?? '' },
    { key: 'amount', label: 'Valor', align: 'right', format: (value: number | string) => formatCurrency(Number(value)) },
    { key: 'created_at', label: 'Generada', format: (value: string) => formatDate(value) },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: '', align: 'right', fit: true },
];
</script>

<template>
    <Layout title="Facturas Persuasivas">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="persuasiveInvoicesRoutes.index().url" :enable-create="manual_generation_enabled && can('treasury.persuasive_invoices.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <UiEmpty
            v-if="persuasiveInvoices.data.length === 0"
            title="Sin facturas persuasivas generadas"
            description="Genera una nueva factura persuasiva para este predio."
        ></UiEmpty>

        <template v-else>
            <UiTable :columns="columns" :rows="persuasiveInvoices.data">
                <template #cell-status="{ row }">
                    <StatusBadge
                        :label="row.deleted_at ? 'Anulada' : 'Activa'"
                        :variant="row.deleted_at ? 'secondary' : 'primary'"
                    ></StatusBadge>
                </template>
                <template #cell-actions="{ row }">
                    <div class="flex justify-end gap-1">
                        <UiButton size="sm" :href="show({ property, persuasive_invoice: row }).url" label="Ver"></UiButton>
                        <ConfirmAction
                            permission="treasury.persuasive_invoices.delete"
                            :label="row.deleted_at ? 'Restaurar' : 'Anular'"
                            :variant="row.deleted_at ? 'primary' : 'danger'"
                            message="¿Confirmar?"
                            @confirm="router.patch(trashedToggle({ property, persuasive_invoice: row }).url)"
                        ></ConfirmAction>
                    </div>
                </template>
            </UiTable>

            <LengthAwarePaginatorLinks :paginator="persuasiveInvoices"></LengthAwarePaginatorLinks>
        </template>
    </Layout>
</template>
