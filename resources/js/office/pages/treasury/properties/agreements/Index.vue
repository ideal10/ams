<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { create, show } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AgreementController';
import { formatDate } from '@/office/formatting';
import { formatCurrency } from '@/shared/formatting/numbers';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAgreement } from '@/office/types/treasury/PropertyTaxAgreement';
import type { Property } from '@/office/types/treasury/Property';
import agreementsRoutes from '@/routes/office/treasury/agreements';
import propertiesRoutes from '@/routes/office/treasury/properties';

const { property, agreements } = defineProps<{
    property: Property;
    agreements: LengthAwarePaginator<PropertyTaxAgreement>;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Acuerdos de Pago">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="agreementsRoutes.index().url" :enable-create="can('treasury.agreements.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="agreements"
            empty-title="Sin acuerdos de pago"
            empty-message="Crea un nuevo acuerdo de pago para este predio."
        >
            <template #headers>
                <th>#</th>
                <th>Vigencias</th>
                <th>Valor total</th>
                <th>Cuotas pagadas</th>
                <th>Abonado</th>
                <th>Saldo</th>
                <th>Fecha</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="agreement in items" :key="agreement.id"
                    :class="{ 'table-secondary': agreement.annulled_at }">
                    <td>{{ agreement.consecutive }}</td>
                    <td>{{ agreement.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(agreement.total_amount) }}</td>
                    <td>{{ agreement.paid_installments_count ?? 0 }} / {{ agreement.installments_count ?? 0 }}</td>
                    <td>{{ formatCurrency(Number(agreement.paid_amount ?? 0)) }}</td>
                    <td>{{ formatCurrency(Number(agreement.total_amount) - Number(agreement.paid_amount ?? 0)) }}</td>
                    <td>{{ formatDate(agreement.agreed_at) }}</td>
                    <td>
                        <StatusBadge
                            :label="agreement.annulled_at ? 'Anulado' : (agreement.paid_at ? 'Pagado' : 'Vigente')"
                            :variant="agreement.annulled_at ? 'secondary' : (agreement.paid_at ? 'primary' : 'success')"
                        ></StatusBadge>
                    </td>
                    <td class="text-end">
                        <Link :href="show({ property, agreement }).url" class="btn btn-sm btn-outline-secondary">
                            Ver
                        </Link>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
