<script setup lang="ts">
import { router } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import { store } from '@/actions/App/Private/Http/Controllers/Treasury/PropertyTax/InvoiceController';
import type { Property } from '@/private/types/treasury/Property';

const { property } = defineProps<{
    property: Property;
}>();
</script>

<template>
    <Layout title="Generar Factura Predial">
        <template #actions>
            <ActionButtons enable-submit @submit="router.post(store(property).url)"></ActionButtons>
        </template>

        <div class="alert alert-info">
            <strong>Generar factura para el predio {{ property.cadastral_code }}</strong>
            <p class="mb-0 mt-1">
                Se calcularán todas las vigencias pendientes de pago y se generará una factura con los montos
                actualizados al día de hoy, incluyendo intereses de mora e incentivos aplicables.
            </p>
        </div>

        <div class="card">
            <div class="card-body">
                <p class="mb-0 text-muted">
                    Al confirmar, el sistema calculará y persistirá automáticamente los impuestos prediales
                    para este predio y generará una factura de pago.
                </p>
            </div>
        </div>
    </Layout>
</template>
