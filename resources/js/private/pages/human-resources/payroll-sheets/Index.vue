<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ConfirmAction from '@/private/components/actions/ConfirmAction.vue';
import { create, show, destroy } from '@/actions/App/Private/Http/Controllers/HumanResources/PayrollSheetController';
import { formatDatetime, formatMonth } from '@/private/formatting';
import type { PayrollSheet } from '@/private/types/human-resources/PayrollSheet';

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
