<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import ConfirmAction from '@/private/components/actions/ConfirmAction.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { create, show, trashedToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxForgiveness } from '@/private/types/treasury/PropertyTaxForgiveness';
import type { Property } from '@/private/types/treasury/Property';

const { property, forgiveness } = defineProps<{
    property: Property;
    forgiveness: LengthAwarePaginator<PropertyTaxForgiveness>;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Condonaciones">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.forgiveness.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="forgiveness"
            empty-title="Sin condonaciones registradas"
            empty-message="Registra una nueva condonación para este predio."
        >
            <template #headers>
                <th>#</th>
                <th>Vigencias</th>
                <th>Monto</th>
                <th>Resolución</th>
                <th>Registrada</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="item in items" :key="item.id" :class="{ 'table-secondary': item.deleted_at }">
                    <td>{{ item.consecutive }}</td>
                    <td>{{ item.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(item.amount) }}</td>
                    <td>{{ item.resolution_number ?? '—' }}</td>
                    <td>{{ formatDate(item.created_at) }}</td>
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
                            message="¿Confirmar?"
                            @confirm="router.patch(trashedToggle({ property, forgiveness: item }).url)"
                        ></ConfirmAction>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
