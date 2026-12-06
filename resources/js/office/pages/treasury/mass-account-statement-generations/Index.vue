<script setup lang="ts">
import { usePermissions } from '@/office/composables/usePermissions';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/office/layouts/PropertyTax.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import ResourceTable from '@/office/components/tables/ResourceTable.vue';
import BackgroundJobStateBadge from '@/office/components/status/BackgroundJobStateBadge.vue';
import { create, show } from '@/actions/App/Office/Http/Controllers/Treasury/PropertyTax/MassAccountStatementGenerationController';
import { formatDate } from '@/office/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxMassAccountStatementGeneration } from '@/office/types/treasury/PropertyTaxMassAccountStatementGeneration';

const { generations } = defineProps<{
    generations: LengthAwarePaginator<PropertyTaxMassAccountStatementGeneration>;
}>();

const { can } = usePermissions();
</script>

<template>
    <Layout title="Generación Masiva de Estados de Cuenta">
        <template #actions>
            <ActionButtons :enable-create="can('treasury.mass_account_statement_generations.create')" @create="router.get(create().url)"></ActionButtons>
        </template>

        <ResourceTable
            :paginator="generations"
            empty-title="Sin generaciones"
            empty-message="Crea una nueva generación masiva de estados de cuenta."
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
                        <Link :href="show(g).url" class="btn btn-sm btn-outline-secondary">
                            Ver
                        </Link>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
