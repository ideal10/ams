<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import { create, show, trashedToggle } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/ExemptionController';
import { formatDate, formatCurrency } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import { exemptionKindLabels, type PropertyTaxExemption, type PropertyTaxExemptionKind } from '@/office/types/treasury/PropertyTaxExemption';
import type { Property } from '@/office/types/treasury/Property';
import exemptionsRoutes from '@/routes/office/treasury/exemptions';
import propertiesRoutes from '@/routes/office/treasury/properties';

const { property, exemptions } = defineProps<{
    property: Property;
    exemptions: LengthAwarePaginator<PropertyTaxExemption>;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Exoneraciones y Exentos">
        <template #actions>
            <ActionButtons :back-href="propertiesRoutes.show(property.id!).url" :search-href="exemptionsRoutes.index().url" :enable-create="can('treasury.exemptions.create')" @create="router.get(create(property))"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="exemptions"
            empty-title="Sin exoneraciones ni exentos registrados"
            empty-message="Registra una nueva exoneración o exento para este predio."
        >
            <template #headers>
                <th>#</th>
                <th>Tipo</th>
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
                    <td>{{ exemptionKindLabels[item.kind as PropertyTaxExemptionKind] }}</td>
                    <td>{{ item.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(item.amount) }}</td>
                    <td>{{ item.resolution_number ?? item.document_filename ?? '—' }}</td>
                    <td>{{ formatDate(item.created_at) }}</td>
                    <td>{{ item.creator?.name ?? '—' }}</td>
                    <td>
                        <StatusBadge
                            :label="item.deleted_at ? 'Anulado' : 'Activo'"
                            :variant="item.deleted_at ? 'secondary' : 'primary'"
                        ></StatusBadge>
                    </td>
                    <td class="text-end">
                        <Link :href="show({ property, exemption: item }).url" class="btn btn-sm btn-outline-secondary me-1">
                            Ver
                        </Link>
                        <ConfirmAction
                            permission="treasury.exemptions.delete"
                            :label="item.deleted_at ? 'Restaurar' : 'Anular'"
                            :variant="item.deleted_at ? 'primary' : 'danger'"
                            message="Anular reabre sus vigencias y reversa su comprobante contable. ¿Confirmar?"
                            @confirm="router.patch(trashedToggle({ property, exemption: item }).url)"
                        ></ConfirmAction>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
