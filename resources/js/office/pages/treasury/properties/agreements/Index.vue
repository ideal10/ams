<script setup lang="ts">
import { computed } from 'vue';
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { create, show } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AgreementController';
import { formatDate } from '@/office/formatting';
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

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'years', label: 'Vigencias', format: (value: Array<number> | undefined) => value?.join(', ') ?? '' },
    { key: 'total_amount', label: 'Valor total', format: 'money' },
    { key: 'installments_paid', label: 'Cuotas pagadas' },
    { key: 'paid_amount', label: 'Abonado', format: 'money' },
    { key: 'balance', label: 'Saldo', format: 'money' },
    { key: 'agreed_at', label: 'Fecha', format: (value: string | null) => formatDate(value) },
    { key: 'status', label: 'Estado' },
    { key: 'actions', label: '' },
];

const rows = computed(() => agreements.data.map((agreement) => ({
    ...agreement,
    total_amount: Number(agreement.total_amount),
    installments_paid: `${agreement.paid_installments_count ?? 0} / ${agreement.installments_count ?? 0}`,
    paid_amount: Number(agreement.paid_amount ?? 0),
    balance: Number(agreement.total_amount) - Number(agreement.paid_amount ?? 0),
})));
</script>

<template>
    <Layout title="Acuerdos de Pago">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="agreementsRoutes.index().url" :enable-create="can('treasury.agreements.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <UiTable
            fill
            :columns="columns"
            :rows="rows"
            :row-tone="(agreement) => (agreement.annulled_at ? 'neutral' : undefined)"
            empty="Sin acuerdos de pago. Crea un nuevo acuerdo de pago para este predio."
        >
            <template #cell-status="{ row }">
                <StatusBadge
                    :label="row.annulled_at ? 'Anulado' : (row.paid_at ? 'Pagado' : 'Vigente')"
                    :variant="row.annulled_at ? 'secondary' : (row.paid_at ? 'primary' : 'success')"
                ></StatusBadge>
            </template>
            <template #cell-actions="{ row }">
                <UiButton size="sm" label="Ver" :href="show({ property, agreement: row }).url"></UiButton>
            </template>
        </UiTable>

        <LengthAwarePaginatorLinks v-if="agreements.data.length > 0" :paginator="agreements"></LengthAwarePaginatorLinks>
    </Layout>
</template>
