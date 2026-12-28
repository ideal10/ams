<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { UiBadge, UiDetails, UiEmpty, UiPanel, UiTable, type UiColumn } from '@ideal10/stylebook';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import { index, destroy } from '@/actions/App/Office/Http/Controllers/HumanResources/PayrollSheetController';
import { formatDatetime, formatMonth, formatFloat } from '@/office/formatting';
import type { PayrollSheet } from '@/office/types/human-resources/PayrollSheet';
import payrollSheetsRoutes from '@/routes/office/payroll_sheets';

const { payrollSheet } = defineProps<{
    payrollSheet: PayrollSheet;
}>();

const status = payrollSheet.approved
    ? { label: 'Aprobada', tone: 'success' as const }
    : payrollSheet.deleted_at ? { label: 'Anulada', tone: 'neutral' as const } : { label: 'Activa', tone: 'primary' as const };

const details = [
    { label: 'Archivo', value: payrollSheet.filename },
    { label: 'Vigencia', value: payrollSheet.fiscal_year },
    { label: 'Mes', value: formatMonth(payrollSheet.month) },
    { label: 'Operador', value: payrollSheet.operator },
    { label: 'Responsable', value: payrollSheet.user?.name ?? 'Sin usuario' },
    { label: 'Cargada', value: formatDatetime(payrollSheet.created_at) },
    { label: 'Estado', key: 'status' },
];

const yesNo = (value: boolean) => (value ? 'Sí' : 'No');

const columns: UiColumn[] = [
    { key: 'identification_number', label: 'Identificación' },
    { key: 'days', label: 'Días', align: 'right' },
    { key: 'is_vacation', label: 'Vacaciones', format: yesNo },
    { key: 'is_sick_leave', label: 'Incapacidad', format: yesNo },
    { key: 'ibc', label: 'IBC', align: 'right', format: (value: number) => formatFloat(value) },
    { key: 'total_health', label: 'Salud total', align: 'right', format: (value: number) => formatFloat(value) },
    { key: 'total_pension', label: 'Pensión total', align: 'right', format: (value: number) => formatFloat(value) },
];
</script>

<template>
    <Layout title="Planilla de Nómina">
        <template #actions>
            <ActionButtons create-route="office.payroll_sheets.create" :create-href="payrollSheetsRoutes.create().url" :back-href="payrollSheetsRoutes.index().url">
                <ConfirmAction bar icon="ban"
                    permission="human_resources.payroll_sheets.delete"
                    v-if="!(payrollSheet.approved || payrollSheet.deleted_at)"
                    label="Anular"
                    message="¿Confirmar anulación?"
                    @confirm="router.delete(destroy(payrollSheet).url, { onSuccess: () => router.get(index().url) })"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <UiPanel title="Datos de la Planilla">
            <UiDetails :items="details">
                <template #status>
                    <UiBadge :tone="status.tone" :label="status.label"></UiBadge>
                </template>
            </UiDetails>
        </UiPanel>

        <UiEmpty v-if="!payrollSheet.entries?.length" title="Sin registros" text="Esta planilla no tiene registros."></UiEmpty>

        <UiTable v-else fill :columns="columns" :rows="payrollSheet.entries"></UiTable>
    </Layout>
</template>
