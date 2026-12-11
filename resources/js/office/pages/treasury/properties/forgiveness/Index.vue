<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { create, show, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxForgiveness } from '@/office/types/treasury/PropertyTaxForgiveness';
import type { Property } from '@/office/types/treasury/Property';
import forgivenessRoutes from '@/routes/office/treasury/forgiveness';
import propertiesRoutes from '@/routes/office/treasury/properties';

const { property, forgiveness } = defineProps<{
    property: Property;
    forgiveness: LengthAwarePaginator<PropertyTaxForgiveness>;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Prescripciones">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="forgivenessRoutes.index().url" :enable-create="can('treasury.forgiveness.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="forgiveness"
            empty-title="Sin prescripciones registradas"
            empty-message="Registra una nueva prescripción para este predio."
        >
            <template #headers>
                <th>#</th>
                <th>Vigencias</th>
                <th>Monto</th>
                <th>Soporte</th>
                <th>Registrada</th>
                <th>Por</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="item in items" :key="item.id" :class="{ 'table-secondary': item.deleted_at }">
                    <td>{{ item.consecutive }}</td>
                    <td>{{ item.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(item.amount) }}</td>
                    <td>{{ item.resolution_number ?? item.document_filename ?? '—' }}</td>
                    <td>{{ formatDate(item.created_at) }}</td>
                    <td>{{ item.creator?.name ?? '—' }}</td>
                    <td>
                        <StatusBadge
                            :label="item.deleted_at ? 'Anulada' : 'Activa'"
                            :variant="item.deleted_at ? 'secondary' : 'primary'"
                        ></StatusBadge>
                    </td>
                    <td class="text-end">
                        <Link :href="show({ property, forgiveness: item }).url" class="btn btn-sm btn-outline-secondary me-1">
                            Ver
                        </Link>
                        <ConfirmAction
                            permission="treasury.forgiveness.delete"
                            :label="item.deleted_at ? 'Restaurar' : 'Anular'"
                            :variant="item.deleted_at ? 'primary' : 'danger'"
                            message="Anular la prescripción reabre sus vigencias y reversa su comprobante contable. ¿Confirmar?"
                            @confirm="router.patch(trashedToggle({ property, forgiveness: item }).url)"
                        ></ConfirmAction>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
