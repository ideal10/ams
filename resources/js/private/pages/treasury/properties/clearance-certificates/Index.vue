<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import LengthAwarePaginatorLinks from '@/shared/components/pagination/LengthAwarePaginatorLinks.vue';
import { create, show, trashedToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ClearanceCertificateController';
import { formatDate } from '@/private/formatting';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import type { PropertyTaxClearanceCertificate } from '@/private/types/treasury/PropertyTaxClearanceCertificate';
import type { Property } from '@/private/types/treasury/Property';

const { property, clearanceCertificates } = defineProps<{
    property: Property;
    clearanceCertificates: LengthAwarePaginator<PropertyTaxClearanceCertificate>;
}>();
</script>

<template>
    <Layout title="Paz y Salvos">
        <template #actions>
            <ActionButtons enable-create @create="router.get(create(property))"></ActionButtons>
        </template>

        <div class="table-responsive">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>#</th>
                        <th>Propósito</th>
                        <th>Válido hasta</th>
                        <th>Expedido</th>
                        <th>Estado</th>
                        <th></th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-if="clearanceCertificates.data.length === 0">
                        <td colspan="6" class="text-center text-muted">Sin paz y salvos generados</td>
                    </tr>
                    <tr v-for="certificate in clearanceCertificates.data" :key="certificate.id"
                        :class="{ 'table-secondary': certificate.deleted_at }">
                        <td>{{ certificate.consecutive }}</td>
                        <td>{{ certificate.purpose ?? '—' }}</td>
                        <td>{{ formatDate(certificate.valid_until) }}</td>
                        <td>{{ formatDate(certificate.created_at) }}</td>
                        <td>
                            <span v-if="certificate.deleted_at" class="badge bg-secondary">Anulado</span>
                            <span v-else class="badge bg-primary">Activo</span>
                        </td>
                        <td class="text-end">
                            <Link :href="show({ property, clearance_certificate: certificate }).url" class="btn btn-sm btn-outline-secondary me-1">
                                Ver
                            </Link>
                            <button class="btn btn-sm btn-outline-warning"
                                @click="router.patch(trashedToggle({ property, clearance_certificate: certificate }).url)">
                                {{ certificate.deleted_at ? 'Restaurar' : 'Anular' }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <LengthAwarePaginatorLinks :paginator="clearanceCertificates"></LengthAwarePaginatorLinks>
    </Layout>
</template>
