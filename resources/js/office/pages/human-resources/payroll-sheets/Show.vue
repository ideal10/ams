<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import { index, destroy } from '@/actions/App/Office/Http/Controllers/HumanResources/PayrollSheetController';
import { formatDatetime, formatMonth, formatFloat } from '@/office/formatting';
import type { PayrollSheet } from '@/office/types/human-resources/PayrollSheet';
import payrollSheetsRoutes from '@/routes/office/payroll_sheets';

const { payrollSheet } = defineProps<{
    payrollSheet: PayrollSheet;
}>();
</script>

<template>
    <Layout title="Planilla de Nómina">
        <template #actions>
            <ActionButtons create-route="office.payroll_sheets.create" :create-href="payrollSheetsRoutes.create().url" :back-href="payrollSheetsRoutes.index().url">
                <ConfirmAction bar icon="bi-slash-circle"
                    permission="human_resources.payroll_sheets.delete"
                    v-if="!(payrollSheet.approved || payrollSheet.deleted_at)"
                    label="Anular"
                    message="¿Confirmar anulación?"
                    @confirm="router.delete(destroy(payrollSheet).url, { onSuccess: () => router.get(index().url) })"
                ></ConfirmAction>
            </ActionButtons>
        </template>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos de la Planilla</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Archivo</dt>
                            <dd class="col-sm-7">{{ payrollSheet.filename }}</dd>
                            <dt class="col-sm-5">Vigencia</dt>
                            <dd class="col-sm-7">{{ payrollSheet.fiscal_year }}</dd>
                            <dt class="col-sm-5">Mes</dt>
                            <dd class="col-sm-7">{{ formatMonth(payrollSheet.month) }}</dd>
                            <dt class="col-sm-5">Operador</dt>
                            <dd class="col-sm-7">{{ payrollSheet.operator }}</dd>
                            <dt class="col-sm-5">Responsable</dt>
                            <dd class="col-sm-7">{{ payrollSheet.user?.name ?? 'Sin usuario' }}</dd>
                            <dt class="col-sm-5">Cargada</dt>
                            <dd class="col-sm-7">{{ formatDatetime(payrollSheet.created_at) }}</dd>
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <span v-if="payrollSheet.approved" class="badge bg-success">Aprobada</span>
                                <span v-else-if="payrollSheet.deleted_at" class="badge bg-secondary">Anulada</span>
                                <span v-else class="badge bg-primary">Activa</span>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>

        <ResourceTable
            :items="payrollSheet.entries ?? []"
            empty-title="Sin registros"
            empty-message="Esta planilla no tiene registros."
        >
            <template #headers>
                <th>Identificación</th>
                <th>Días</th>
                <th>Vacaciones</th>
                <th>Incapacidad</th>
                <th>IBC</th>
                <th>Salud total</th>
                <th>Pensión total</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="entry in items" :key="entry.id">
                    <td>{{ entry.identification_number }}</td>
                    <td>{{ entry.days }}</td>
                    <td>{{ entry.is_vacation ? 'Sí' : 'No' }}</td>
                    <td>{{ entry.is_sick_leave ? 'Sí' : 'No' }}</td>
                    <td>{{ formatFloat(entry.ibc) }}</td>
                    <td>{{ formatFloat(entry.total_health) }}</td>
                    <td>{{ formatFloat(entry.total_pension) }}</td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
