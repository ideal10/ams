<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { create, show } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/MassAccountStatementGenerationController';
import { formatDate } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxMassAccountStatementGeneration } from '@/private/types/treasury/PropertyTaxMassAccountStatementGeneration';

const { generations } = defineProps<{
    generations: LengthAwarePaginator<PropertyTaxMassAccountStatementGeneration>;
}>();

const stateBadge: Record<string, string> = {
    pending: 'bg-secondary',
    processing: 'bg-warning text-dark',
    completed: 'bg-success',
    failed: 'bg-danger',
};

const stateLabel: Record<string, string> = {
    pending: 'Pendiente',
    processing: 'Procesando',
    completed: 'Completado',
    failed: 'Error',
};
</script>

<template>
    <Layout title="Generación Masiva de Estados de Cuenta">
        <template #actions>
            <ActionButtons enable-create @create="router.get(create().url)"></ActionButtons>
        </template>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Nombre</th>
                        <th>Vigencias</th>
                        <th>Estado</th>
                        <th>Creado</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="generations.data.length === 0">
                        <td colspan="5" class="text-center text-muted">Sin generaciones</td>
                    </tr>
                    <tr v-for="g in generations.data" :key="g.id">
                        <td>{{ g.name ?? '—' }}</td>
                        <td>{{ g.from_year ?? '—' }} – {{ g.to_year ?? '—' }}</td>
                        <td>
                            <span class="badge" :class="stateBadge[g.state ?? 'pending']">
                                {{ stateLabel[g.state ?? 'pending'] }}
                            </span>
                        </td>
                        <td>{{ formatDate(g.created_at) }}</td>
                        <td class="text-end">
                            <button class="btn btn-sm btn-outline-secondary"
                                @click="router.get(show(g).url)">
                                Ver
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <LengthAwarePaginatorLinks :paginator="generations"></LengthAwarePaginatorLinks>
    </Layout>
</template>
