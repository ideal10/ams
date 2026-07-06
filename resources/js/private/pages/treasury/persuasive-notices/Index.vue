<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ResourceTable from '@/private/components/tables/ResourceTable.vue';
import { formatDate, formatCurrency } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { Property } from '@/private/types/treasury/Property';
import { show, download, word } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/PersuasiveNoticeController';

interface PersuasiveNoticeRow {
    id: string;
    consecutive: number;
    amount: number;
    years: number[];
    notice_date: string;
    created_at: string;
    deleted_at: string | null;
    property?: Property;
}

defineProps<{
    notices: LengthAwarePaginator<PersuasiveNoticeRow>;
}>();
</script>

<template>
    <Layout title="Facturas Persuasivas">
        <ResourceTable
            :paginator="notices"
            empty-title="No hay facturas persuasivas registradas."
        >
            <template #headers>
                <th>#</th>
                <th>Predio</th>
                <th>Vigencias</th>
                <th>Total</th>
                <th>Fecha factura</th>
                <th>Estado</th>
                <th></th>
            </template>
            <template #rows="{ items }">
                <tr v-for="notice in items" :key="notice.id"
                    :class="{ 'table-secondary': notice.deleted_at }">
                    <td>{{ notice.consecutive }}</td>
                    <td>{{ notice.property?.cadastral_code ?? '—' }}</td>
                    <td>{{ notice.years?.join(', ') }}</td>
                    <td>{{ formatCurrency(notice.amount) }}</td>
                    <td>{{ formatDate(notice.notice_date) }}</td>
                    <td>
                        <span v-if="notice.deleted_at" class="badge bg-secondary">Anulada</span>
                        <span v-else class="badge bg-primary">Activa</span>
                    </td>
                    <td class="text-end text-nowrap">
                        <template v-if="notice.property">
                            <button
                                class="btn btn-sm btn-outline-secondary"
                                @click="router.get(show({ property: notice.property!, persuasive_notice: notice }).url)"
                            >Ver</button>
                            <a
                                :href="download({ property: notice.property!, persuasive_notice: notice }).url"
                                class="btn btn-sm btn-outline-primary ms-1"
                            >PDF</a>
                            <a
                                :href="word({ property: notice.property!, persuasive_notice: notice }).url"
                                class="btn btn-sm btn-outline-secondary ms-1"
                            >Word</a>
                        </template>
                    </td>
                </tr>
            </template>
        </ResourceTable>
    </Layout>
</template>
