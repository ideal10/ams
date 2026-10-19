<script setup lang="ts">
import { usePermissions } from '@/private/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import ConfirmAction from '@/private/components/actions/ConfirmAction.vue';
import { create, show, destroy } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController';
import { formatDate } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PersuasiveInvoiceGeneration } from '@/private/types/treasury/PersuasiveInvoiceGeneration';

const { generations } = defineProps<{
    generations: LengthAwarePaginator<PersuasiveInvoiceGeneration>;
}>();

const stateVariant: Record<string, 'success' | 'danger' | 'warning' | 'secondary' | 'primary'> = {
    pending: 'secondary',
    processing: 'warning',
    completed: 'success',
    failed: 'danger',
};

const stateLabel: Record<string, string> = {
    pending: 'Pendiente',
    processing: 'Procesando',
    completed: 'Completado',
    failed: 'Error',
};

const { can } = usePermissions();
</script>

<template>
    <Layout title="Generación Masiva de Facturas">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.persuasive_invoice_generations.create')" @create="router.get(create().url)"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="generations"
            empty-title="Sin generaciones"
            empty-message="Crea una nueva generación de facturas persuasivas."
        >
            <template #headers>
                <th>Nombre</th>
                <th>Vigencias</th>
                <th>Estado</th>
                <th>Creado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="g in items" :key="g.id">
                    <td>{{ g.name ?? '—' }}</td>
                    <td>{{ g.from_year ?? '—' }} – {{ g.to_year ?? '—' }}</td>
                    <td>
                        <StatusBadge :label="stateLabel[g.state ?? 'pending']" :variant="stateVariant[g.state ?? 'pending']"></StatusBadge>
                    </td>
                    <td>{{ formatDate(g.created_at) }}</td>
                    <td class="text-end">
                        <Link :href="show(g).url" class="btn btn-sm btn-outline-secondary me-1">
                            Ver
                        </Link>
                        <ConfirmAction
                            permission="treasury.persuasive_invoice_generations.delete"
                            v-if="g.state !== 'processing'"
                            label="Eliminar"
                            message="¿Confirmar eliminación?"
                            @confirm="router.delete(destroy(g).url)"
                        ></ConfirmAction>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
