<script setup lang="ts">
import { useForm, usePage } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ErrorAlert from '@/private/components/state/ErrorAlert.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/AuthorizedInvoiceController';
import { formatDate } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxAccountStatement } from '@/private/types/treasury/PropertyTaxAccountStatement';
import type { Property } from '@/private/types/treasury/Property';

const { property, accountStatements } = defineProps<{
    property: Property;
    accountStatements: LengthAwarePaginator<PropertyTaxAccountStatement>;
}>();

const page = usePage<{ errors: Record<string, string> }>();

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

        <div class="alert alert-info">
            Selecciona el estado de cuenta a partir del cual se generará la factura autorizada.
        </div>

        <ResourceTable
            :paginator="accountStatements"
            empty-title="Sin estados de cuenta disponibles"
            empty-message="Genera un estado de cuenta para este predio antes de generar una factura autorizada."
        >
            <template #headers>
                <th>#</th>
                <th>Vigencias</th>
                <th>Válido hasta</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="statement in items" :key="statement.id">
                    <td>{{ statement.consecutive }}</td>
                    <td>{{ statement.years?.join(', ') }}</td>
                    <td>{{ formatDate(statement.valid_before) }}</td>
                    <td class="text-end">
                        <button type="button" class="btn btn-sm btn-outline-primary" @click="selectStatement(statement)">
                            Generar
                        </button>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
