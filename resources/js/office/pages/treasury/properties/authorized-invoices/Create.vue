<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import ErrorAlert from '@/office/components/state/ErrorAlert.vue';
import Layout from '@/office/layouts/PropertyTax.vue';
import { UiAlert, UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { store } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';
import { formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAccountStatement } from '@/office/types/treasury/PropertyTaxAccountStatement';
import type { Property } from '@/office/types/treasury/Property';

const page = usePage<{ errors: Record<string, string> }>();

const { property, accountStatements } = defineProps<{
    property: Property;
    accountStatements: LengthAwarePaginator<PropertyTaxAccountStatement>;
}>();

const columns: UiColumn[] = [
    { key: 'consecutive', label: '#' },
    { key: 'years', label: 'Vigencias', format: (value: Array<number> | undefined) => value?.join(', ') ?? '' },
    { key: 'valid_before', label: 'Válido hasta', format: (value: string | null) => formatDate(value) },
    { key: 'actions', label: '' },
];

const form = useForm({
    account_statement_id: null as string | null,
});

function selectStatement(statement: PropertyTaxAccountStatement) {
    form.account_statement_id = statement.id ?? null;
    form.post(store(property).url);
}
</script>

<template>
    <Layout title="Generar Factura Autorizada">
        <ErrorAlert v-if="page.props.errors?.error" :message="page.props.errors.error"></ErrorAlert>
        <UiAlert tone="info" message="Selecciona el estado de cuenta a partir del cual se generará la factura autorizada."></UiAlert>

        <UiTable
            fill
            :columns="columns"
            :rows="accountStatements.data"
            empty="Sin estados de cuenta disponibles. Genera un estado de cuenta para este predio antes de generar una factura autorizada."
        >
            <template #cell-actions="{ row }">
                <UiButton size="sm" label="Generar" @click="selectStatement(row)"></UiButton>
            </template>
        </UiTable>

        <LengthAwarePaginatorLinks v-if="accountStatements.data.length > 0" :paginator="accountStatements"></LengthAwarePaginatorLinks>
    </Layout>
</template>
