<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { router } from '@inertiajs/vue3';
import { UiButton, UiTable, type UiColumn } from '@ideal10/stylebook';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import PaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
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

const columns: UiColumn[] = [
    { key: 'name', label: 'Nombre' },
    { key: 'years', label: 'Vigencias' },
    { key: 'state', label: 'Estado' },
    { key: 'created_at', label: 'Creado' },
    { key: 'actions', label: '', align: 'right' },
];
</script>

<template>
    <Layout title="Generación Masiva de Facturas">
        <template #actions>
            <ActionButtons :enable-create="mass_generation_enabled && can('treasury.persuasive_invoice_generations.create')" @create="router.get(create().url)"></ActionButtons>
        </template>

        <UiTable
            :columns="columns"
            :rows="generations.data"
            empty="Sin generaciones. Crea una nueva generación de facturas persuasivas."
            openable
            @open="(g: PersuasiveInvoiceGeneration) => router.get(show(g).url)"
        >
            <template #cell-name="{ row }">{{ row.name ?? '—' }}</template>
            <template #cell-years="{ row }">{{ row.from_year ?? '—' }} – {{ row.to_year ?? '—' }}</template>
            <template #cell-state="{ row }">
                <BackgroundJobStateBadge :state="row.state"></BackgroundJobStateBadge>
            </template>
            <template #cell-created_at="{ row }">{{ formatDate(row.created_at) }}</template>
            <template #cell-actions="{ row }">
                <div class="flex items-center justify-end gap-1">
                    <UiButton size="sm" :href="show(row).url">Ver</UiButton>
                    <ConfirmAction
                        permission="treasury.persuasive_invoice_generations.delete"
                        v-if="row.state !== 'processing'"
                        label="Eliminar"
                        message="¿Confirmar eliminación?"
                        @confirm="router.delete(destroy(row).url)"
                    ></ConfirmAction>
                </div>
            </template>
        </UiTable>

        <PaginatorLinks v-if="generations.data.length > 0" :paginator="generations"></PaginatorLinks>
    </Layout>
</template>
