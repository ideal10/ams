<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import { create, show, destroy } from '@/actions/App/Office/Http/Controllers/HumanResources/PayrollSheetController';
import { formatDatetime, formatMonth } from '@/office/formatting';
import type { PayrollSheet } from '@/office/types/human-resources/PayrollSheet';

const { payrollSheets } = defineProps<{
    payrollSheets: Array<PayrollSheet>;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Planillas de Nómina">
        <template #actions>
            <ActionButtons :enable-create="can('human_resources.payroll_sheets.create')" @create="router.get(create().url)"></ActionButtons>
        </template>

        <ResourceTable
            :items="payrollSheets"
            empty-title="Sin planillas cargadas"
            empty-message="Carga una nueva planilla para comenzar."
        >
            <template #headers>
                <th>#</th>
                <th>Archivo</th>
                <th>Vigencia</th>
                <th>Mes</th>
                <th>Operador</th>
                <th>Responsable</th>
                <th>Cargada</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="payrollSheet in items" :key="payrollSheet.id"
                    :class="{ 'table-secondary': payrollSheet.deleted_at }">
                    <td>{{ payrollSheet.id }}</td>
                    <td>{{ payrollSheet.filename }}</td>
                    <td>{{ payrollSheet.fiscal_year }}</td>
                    <td>{{ formatMonth(payrollSheet.month) }}</td>
                    <td>{{ payrollSheet.operator }}</td>
                    <td>{{ payrollSheet.user?.name ?? 'Sin usuario' }}</td>
                    <td>{{ formatDatetime(payrollSheet.created_at) }}</td>
                    <td>
                        <span v-if="payrollSheet.approved" class="badge bg-success">Aprobada</span>
                        <span v-else-if="payrollSheet.deleted_at" class="badge bg-secondary">Anulada</span>
                        <span v-else class="badge bg-primary">Activa</span>
                    </td>
                    <td class="text-end">
                        <Link :href="show(payrollSheet).url" class="btn btn-sm btn-outline-secondary me-1">
                            Ver
                        </Link>
                        <ConfirmAction
                            permission="human_resources.payroll_sheets.delete"
                            v-if="!(payrollSheet.approved || payrollSheet.deleted_at)"
                            label="Anular"
                            message="¿Confirmar anulación?"
                            @confirm="router.delete(destroy(payrollSheet).url)"
                        ></ConfirmAction>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
