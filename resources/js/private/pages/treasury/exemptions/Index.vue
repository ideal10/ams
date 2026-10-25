<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import { exemptionKindLabels, type PropertyTaxExemption, type PropertyTaxExemptionKind } from '@/private/types/treasury/PropertyTaxExemption';
import { index as propertiesIndex } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyController';
import { show, download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ExemptionController';

defineProps<{
    exemptions: LengthAwarePaginator<PropertyTaxExemption>;
}>();

const subRoutePrefix = 'private.treasury.properties.exemptions';

const { can } = usePermissions();
</script>

<template>
    <Layout title="Exoneraciones y Exentos">
        <template #actions>
            <ActionButtons
                :enable-create="can('treasury.exemptions.create')"
                disable-go-back
                @create="router.get(propertiesIndex({ mergeQuery: { to_route: subRoutePrefix + '.create' }}))"
            ></ActionButtons>
        </template>

        <ResourceTable :paginator="exemptions" empty-title="Sin exoneraciones ni exentos registrados.">
            <template #headers>
                <th>#</th>
                <th>Tipo</th>
                <th>Predio</th>
                <th>Vigencias</th>
                <th>Monto</th>
                <th>Registrada</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="item in items" :key="item.id" :class="{ 'table-secondary': item.deleted_at }">
                    <td>{{ item.consecutive }}</td>
                    <td>{{ exemptionKindLabels[item.kind as PropertyTaxExemptionKind] }}</td>
                    <td>{{ item.property?.cadastral_code ?? '—' }}</td>
                    <td>{{ item.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(item.amount) }}</td>
                    <td>{{ formatDate(item.created_at) }}</td>
                    <td>
                        <StatusBadge
                            :label="item.deleted_at ? 'Anulado' : 'Activo'"
                            :variant="item.deleted_at ? 'secondary' : 'primary'"
                        ></StatusBadge>
                    </td>
                    <td class="text-end text-nowrap">
                        <template v-if="item.property">
                            <Link :href="show({ property: item.property!, exemption: item }).url" class="btn btn-sm btn-outline-secondary">
                                Ver
                            </Link>
                            <a :href="download({ property: item.property!, exemption: item }).url" class="btn btn-sm btn-outline-primary ms-1">
                                PDF
                            </a>
                        </template>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
