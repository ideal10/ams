<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { create, show, trashedToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ForgivenessController';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxForgiveness } from '@/private/types/treasury/PropertyTaxForgiveness';
import type { Property } from '@/private/types/treasury/Property';

const { property, forgiveness } = defineProps<{
    property: Property;
    forgiveness: LengthAwarePaginator<PropertyTaxForgiveness>;
}>();
</script>

<template>
    <Layout title="Condonaciones">
        <template #actions>
            <ActionButtons enable-create @create="router.get(create(property))"></ActionButtons>
        </template>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Vigencias</th>
                        <th>Monto</th>
                        <th>Resolución</th>
                        <th>Registrada</th>
                        <th>Estado</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="forgiveness.data.length === 0">
                        <td colspan="7" class="text-center text-muted">Sin condonaciones registradas</td>
                    </tr>
                    <tr v-for="item in forgiveness.data" :key="item.id"
                        :class="{ 'table-secondary': item.deleted_at }">
                        <td>{{ item.consecutive }}</td>
                        <td>{{ item.years?.join(', ') }}</td>
                        <td>{{ formatCurrency(item.amount) }}</td>
                        <td>{{ item.resolution_number ?? '—' }}</td>
                        <td>{{ formatDate(item.created_at) }}</td>
                        <td>
                            <span v-if="item.deleted_at" class="badge bg-secondary">Anulada</span>
                            <span v-else class="badge bg-primary">Activa</span>
                        </td>
                        <td class="text-end">
                            <Link :href="show({ property, forgiveness: item }).url" class="btn btn-sm btn-outline-secondary me-1">
                                Ver
                            </Link>
                            <button class="btn btn-sm btn-outline-warning"
                                @click="router.patch(trashedToggle({ property, forgiveness: item }).url)">
                                {{ item.deleted_at ? 'Restaurar' : 'Anular' }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <LengthAwarePaginatorLinks :paginator="forgiveness"></LengthAwarePaginatorLinks>
    </Layout>
</template>
