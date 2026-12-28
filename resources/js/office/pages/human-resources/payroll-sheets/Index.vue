<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiBadge, UiButton, UiEmpty, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import { create, show, destroy } from '@/actions/App/Office/Http/Controllers/HumanResources/PayrollSheetController';
import { formatDatetime, formatMonth } from '@/office/formatting';
import type { PayrollSheet } from '@/office/types/human-resources/PayrollSheet';

const { payrollSheets } = defineProps<{
    payrollSheets: Array<PayrollSheet>;
}>();

const { can } = usePermissions();

const columns: UiColumn[] = [
    { key: 'id', label: '#', width: '4rem' },
    { key: 'filename', label: 'Archivo' },
    { key: 'fiscal_year', label: 'Vigencia' },
    { key: 'month', label: 'Mes', format: (value: number) => formatMonth(value) },
    { key: 'operator', label: 'Operador' },
    { key: 'user', label: 'Responsable' },
    { key: 'created_at', label: 'Cargada', format: (value: string) => formatDatetime(value), nowrap: true },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: '', align: 'right', fit: true },
];

function statusOf(payrollSheet: PayrollSheet): { label: string; tone: 'success' | 'neutral' | 'primary' } {
    if (payrollSheet.approved) {
        return { label: 'Aprobada', tone: 'success' };
    }

    return payrollSheet.deleted_at ? { label: 'Anulada', tone: 'neutral' } : { label: 'Activa', tone: 'primary' };
}
</script>

<template>
    <Layout title="Planillas de Nómina">
        <template #actions>
            <ActionButtons :enable-create="can('human_resources.payroll_sheets.create')" @create="router.get(create().url)"></ActionButtons>
        </template>

        <UiEmpty v-if="payrollSheets.length === 0" title="Sin planillas cargadas" text="Carga una nueva planilla para comenzar."></UiEmpty>

        <UiTable v-else fill :columns="columns" :rows="payrollSheets" openable @open="(payrollSheet: PayrollSheet) => router.get(show(payrollSheet).url)">
            <template #cell-user="{ row }">{{ row.user?.name ?? 'Sin usuario' }}</template>
            <template #cell-status="{ row }">
                <UiBadge :tone="statusOf(row).tone" :label="statusOf(row).label"></UiBadge>
            </template>
            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1">
                    <UiButton size="sm" label="Ver" :href="show(row).url"></UiButton>
                    <ConfirmAction
                        v-if="!(row.approved || row.deleted_at)"
                        permission="human_resources.payroll_sheets.delete"
                        label="Anular"
                        message="¿Confirmar anulación?"
                        @confirm="router.delete(destroy(row).url)"
                    ></ConfirmAction>
                </div>
            </template>
        </UiTable>
    </Layout>
</template>
