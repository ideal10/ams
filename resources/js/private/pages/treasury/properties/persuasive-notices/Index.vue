<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { create, show, trashedToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveNoticeController';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { Property } from '@/private/types/treasury/Property';

interface PersuasiveNoticeRow {
    id: string;
    consecutive: number;
    amount: number;
    years: number[];
    notice_date: string;
    created_at: string;
    deleted_at: string | null;
}

const { property, notices } = defineProps<{
    property: Property;
    notices: LengthAwarePaginator<PersuasiveNoticeRow>;
}>();
</script>

<template>
    <Layout title="Facturas Persuasivas">
        <template #actions>
            <ActionButtons enable-create @create="router.get(create(property).url)"></ActionButtons>
        </template>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Vigencias</th>
                        <th>Total</th>
                        <th>Fecha factura</th>
                        <th>Estado</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="notices.data.length === 0">
                        <td colspan="6" class="text-center text-muted">Sin facturas persuasivas generadas</td>
                    </tr>
                    <tr v-for="notice in notices.data" :key="notice.id"
                        :class="{ 'table-secondary': notice.deleted_at }">
                        <td>{{ notice.consecutive }}</td>
                        <td>{{ notice.years?.join(', ') }}</td>
                        <td>{{ formatCurrency(notice.amount) }}</td>
                        <td>{{ formatDate(notice.notice_date) }}</td>
                        <td>
                            <span v-if="notice.deleted_at" class="badge bg-secondary">Anulada</span>
                            <span v-else class="badge bg-primary">Activa</span>
                        </td>
                        <td class="text-end">
                            <button
                                class="btn btn-sm btn-outline-secondary me-1"
                                @click="router.get(show({ property, persuasive_notice: notice }).url)"
                            >Ver</button>
                            <button class="btn btn-sm btn-outline-warning"
                                @click="router.patch(trashedToggle({ property, persuasive_notice: notice }).url)">
                                {{ notice.deleted_at ? 'Restaurar' : 'Anular' }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <LengthAwarePaginatorLinks :paginator="notices" />
    </Layout>
</template>
