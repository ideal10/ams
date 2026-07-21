<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { download, trashedToggle } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/ClearanceCertificateController';
import { formatDate } from '@/private/formatting';
import type { Property } from '@/private/types/treasury/Property';
import type { PropertyTaxClearanceCertificate } from '@/private/types/treasury/PropertyTaxClearanceCertificate';

const { property, clearanceCertificate } = defineProps<{
    property: Property;
    clearanceCertificate: PropertyTaxClearanceCertificate;
}>();
</script>

<template>
    <Layout title="Paz y Salvo">
        <template #actions>
            <ActionButtons>
                <a :href="download({ property, clearance_certificate: clearanceCertificate }).url" class="btn btn-outline-primary btn-sm">
                    Descargar PDF
                </a>
                <button class="btn btn-outline-warning btn-sm ms-2"
                    @click="router.patch(trashedToggle({ property, clearance_certificate: clearanceCertificate }).url)">
                    {{ clearanceCertificate.deleted_at ? 'Restaurar' : 'Anular' }}
                </button>
            </ActionButtons>
        </template>

        <div class="row g-3 mb-4">
            <div class="col-md-6">
                <div class="card h-100">
                    <div class="card-header">Datos del Paz y Salvo</div>
                    <div class="card-body">
                        <dl class="row mb-0">
                            <dt class="col-sm-5">Consecutivo</dt>
                            <dd class="col-sm-7">{{ clearanceCertificate.consecutive }}</dd>
                            <dt class="col-sm-5">Propósito</dt>
                            <dd class="col-sm-7">{{ clearanceCertificate.purpose ?? '—' }}</dd>
                            <dt class="col-sm-5">Válido hasta</dt>
                            <dd class="col-sm-7">{{ formatDate(clearanceCertificate.valid_until) }}</dd>
                            <dt class="col-sm-5">Expedido</dt>
                            <dd class="col-sm-7">{{ formatDate(clearanceCertificate.created_at) }}</dd>
                            <dt class="col-sm-5">Estado</dt>
                            <dd class="col-sm-7">
                                <span v-if="clearanceCertificate.deleted_at" class="badge bg-secondary">Anulado</span>
                                <span v-else class="badge bg-primary">Activo</span>
                            </dd>
                        </dl>
                    </div>
                </div>
            </div>
        </div>
    </Layout>
</template>
