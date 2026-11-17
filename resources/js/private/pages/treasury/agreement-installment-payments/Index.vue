<script setup lang="ts">
import Layout from '@/private/layouts/PropertyTax.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ResourceFilters from '@/private/components/tables/ResourceFilters.vue';
import FilterField from '@/private/components/filters/FilterField.vue';
import { useTableState } from '@/private/composables/useTableState';
import { formatDatetime } from '@/private/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';

/** A Financiero agreement installment paid through eCollect, as AMS recorded it. */
interface AgreementInstallmentPayment {
    id: string;
    paid_at: string | null;
    ticket: string | null;
    agreement: number | null;
    installment: number | null;
    installments: number | null;
    taxpayer: string | null;
    cadastral_code: string | null;
    amount: string;
}

defineProps<{
    payments: LengthAwarePaginator<AgreementInstallmentPayment>;
}>();

const { state } = useTableState({ agreement: undefined, from: undefined, to: undefined });
</script>

<template>
    <Layout title="Cuotas de Acuerdo Pagadas en Línea">
        <div class="alert alert-info small">
            Cuotas de acuerdos de pago de Financiero pagadas por eCollect. AMS solo registra el pago:
            cada una debe registrarse como abono del acuerdo en Financiero.
        </div>

        <ResourceFilters>
            <FilterField id="filter-agreement" v-model="state.agreement" label="Acuerdo" type="number" placeholder="Número de acuerdo"></FilterField>
            <FilterField id="filter-from" v-model="state.from" label="Desde" type="date"></FilterField>
            <FilterField id="filter-to" v-model="state.to" label="Hasta" type="date"></FilterField>
        </ResourceFilters>

        <ResourceTable
            :paginator="payments"
            empty-title="Sin cuotas de acuerdo pagadas en línea."
        >
            <template #headers>
                <th>Fecha de pago</th>
                <th>Ticket eCollect</th>
                <th>Acuerdo</th>
                <th>Cuota</th>
                <th>Contribuyente</th>
                <th>Código catastral</th>
                <th class="text-end">Valor</th>
            </template>
            <template #rows="{ items }">
                <tr v-for="payment in items" :key="payment.id">
                    <td>{{ formatDatetime(payment.paid_at) }}</td>
                    <td>{{ payment.ticket ?? '—' }}</td>
                    <td>{{ payment.agreement ?? '—' }}</td>
                    <td>{{ payment.installment ?? '—' }}<template v-if="payment.installments"> de {{ payment.installments }}</template></td>
                    <td>{{ payment.taxpayer ?? '—' }}</td>
                    <td>{{ payment.cadastral_code ?? '—' }}</td>
                    <td class="text-end">{{ formatCurrency(payment.amount) }}</td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
