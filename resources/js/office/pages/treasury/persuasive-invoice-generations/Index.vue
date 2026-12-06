<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import BackgroundJobStateBadge from '@/office/components/status/BackgroundJobStateBadge.vue';
import ConfirmAction from '@/office/components/actions/ConfirmAction.vue';
import { create, show, destroy } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/PersuasiveInvoiceGenerationController';
import { formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PersuasiveInvoiceGeneration } from '@/office/types/treasury/PersuasiveInvoiceGeneration';

const { generations, mass_generation_enabled } = defineProps<{
    generations: LengthAwarePaginator<PersuasiveInvoiceGeneration>;
    /** Whether the tenant generates persuasive invoices in mass generation runs. */
    mass_generation_enabled: boolean;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Generación Masiva de Facturas">
        <template #actions>
            <ActionButtons :enable-create="mass_generation_enabled && can('treasury.persuasive_invoice_generations.create')" @create="router.get(create().url)"></ActionButtons>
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
                        <BackgroundJobStateBadge :state="g.state"></BackgroundJobStateBadge>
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
