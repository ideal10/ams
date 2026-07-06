<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import { index } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/NotificationController';
import { download } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/InvoiceController';

interface NotificationInvoice {
    id: string;
    consecutive: number;
    amount: number;
    years: number[];
    created_at: string;
    property: {
        id: string;
        cadastral_code: string;
        latest_main_owner: { name: string; identification_number: string } | null;
        latest_record: { address: string } | null;
    } | null;
}

const props = defineProps<{
    invoices: LengthAwarePaginator<NotificationInvoice>;
    search: string;
}>();

const search = ref(props.search);

function submitSearch() {
    router.get(index().url, { search: search.value }, { preserveState: true, replace: true });
}
</script>

<template>
    <Layout title="Notificaciones — Facturación Masiva">
        <form class="mb-3" @submit.prevent="submitSearch">
            <div class="input-group" style="max-width: 480px">
                <input
                    v-model="search"
                    type="search"
                    class="form-control"
                    placeholder="Consecutivo, propietario, documento o código catastral"
                >
                <button class="btn btn-outline-primary" type="submit">Buscar</button>
            </div>
        </form>

        <table class="table table-hover align-middle">
            <thead>
                <tr>
                    <th>Resolución</th>
                    <th>Código Catastral</th>
                    <th>Propietario</th>
                    <th>Documento</th>
                    <th>Dirección</th>
                    <th>Vigencias</th>
                    <th>Total</th>
                    <th>Fecha</th>
                    <th></th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="invoice in invoices.data" :key="invoice.id">
                    <td>{{ invoice.consecutive }}</td>
                    <td>{{ invoice.property?.cadastral_code }}</td>
                    <td>{{ invoice.property?.latest_main_owner?.name ?? '—' }}</td>
                    <td>{{ invoice.property?.latest_main_owner?.identification_number ?? '—' }}</td>
                    <td>{{ invoice.property?.latest_record?.address ?? '—' }}</td>
                    <td>{{ invoice.years.join(', ') }}</td>
                    <td>{{ invoice.amount }}</td>
                    <td>{{ invoice.created_at }}</td>
                    <td class="text-end">
                        <a
                            v-if="invoice.property"
                            class="btn btn-sm btn-outline-secondary"
                            :href="download([invoice.property.id, invoice.id]).url"
                        >PDF</a>
                    </td>
                </tr>
            </tbody>
        </table>

        <LengthAwarePaginatorLinks :paginator="invoices" />
    </Layout>
</template>
