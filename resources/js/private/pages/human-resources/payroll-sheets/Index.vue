<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { create, show, destroy } from '@/actions/App/Private/Http/Controllers/HumanResources/PayrollSheetController';
import { formatDatetime, formatMonth } from '@/private/formatting';
import type { PayrollSheet } from '@/private/types/human-resources/PayrollSheet';

const { payrollSheets } = defineProps<{
    payrollSheets: Array<PayrollSheet>;
}>();
</script>

<template>
    <Layout title="Planillas de Nómina">
        <template #actions>
            <ActionButtons enable-create @create="router.get(create().url)"></ActionButtons>
        </template>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Archivo</th>
                        <th>Vigencia</th>
                        <th>Mes</th>
                        <th>Operador</th>
                        <th>Responsable</th>
                        <th>Cargada</th>
                        <th>Estado</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="payrollSheets.length === 0">
                        <td colspan="9" class="text-center text-muted">Sin planillas cargadas</td>
                    </tr>
                    <tr v-for="payrollSheet in payrollSheets" :key="payrollSheet.id"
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
                            <button v-if="!(payrollSheet.approved || payrollSheet.deleted_at)"
                                class="btn btn-sm btn-outline-warning"
                                @click="router.delete(destroy(payrollSheet).url)">
                                Anular
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
    </Layout>
</template>
