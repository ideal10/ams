<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue';
import { Link, router } from '@inertiajs/vue3';
import Layout from '@/public/layouts/Default.vue';
import { show } from '@/actions/App/Public/Http/Controllers/Page/PropertyTaxController';
import { formatCurrency, formatTimestamp } from '@/public/formatting';
import type { Property } from '@/private/types/treasury/Property';

type PaymentStatus = 'processing' | 'succeeded' | 'declined' | 'error';

type Payment = {
    id: string;
    status: PaymentStatus;
    amount: number;
    currency: string | null;
    processed_at: string | null;
    years: number[];
};

type PaymentStatusEvent = { status: PaymentStatus; processed_at: string | null };

const props = defineProps<{
    property: Property;
    payment: Payment;
}>();

const status = ref<PaymentStatus>(props.payment.status as PaymentStatus);
const processedAt = ref<string | null>(props.payment.processed_at);

const statusLabel: Record<PaymentStatus, string> = {
    processing: 'Pendiente',
    succeeded: 'Aprobado',
    declined: 'Rechazado',
    error: 'Error',
};

const statusClass: Record<PaymentStatus, string> = {
    processing: 'bg-warning text-dark',
    succeeded: 'bg-success',
    declined: 'bg-danger',
    error: 'bg-danger',
};

const isPending = computed(() => status.value === 'processing');

let channel: ReturnType<typeof window.Echo.channel> | null = null;

onMounted(() => {
    if (isPending.value) {
        channel = window.Echo.channel(`payment.${props.payment.id}`);
        channel.listen('ElectronicPaymentStatusUpdated', (event: PaymentStatusEvent) => {
            status.value = event.status;
            processedAt.value = event.processed_at;
        });
    }
});

onUnmounted(() => {
    if (channel) {
        window.Echo.leaveChannel(`payment.${props.payment.id}`);
    }
});
</script>

<template>
    <Layout>
        <div class="container py-5" style="max-width: 640px;">
            <div class="mb-4">
                <Link class="btn btn-sm btn-outline-secondary" :href="show(property.id as string)">
                    Volver al predio
                </Link>
            </div>

            <div class="card shadow-sm">
                <div class="card-body p-4">
                    <h1 class="h4 fw-semibold mb-1">Resultado del pago</h1>
                    <p class="text-muted small mb-4">
                        Matrícula: {{ property.registration_number ?? 'N/A' }} —
                        Cédula catastral: {{ property.cadastral_code }}
                    </p>

                    <div class="d-flex align-items-center gap-3 mb-4">
                        <span class="badge fs-6 px-3 py-2" :class="statusClass[status]">
                            {{ statusLabel[status] }}
                        </span>

                        <span v-if="isPending" class="text-muted small d-flex align-items-center gap-2">
                            <span class="spinner-border spinner-border-sm" role="status"></span>
                            Esperando confirmación de pago…
                        </span>
                    </div>

                    <dl class="row mb-0">
                        <dt class="col-sm-5 text-muted fw-normal">Vigencias</dt>
                        <dd class="col-sm-7">
                            {{ payment.years.length > 0 ? payment.years.join(', ') : '—' }}
                        </dd>

                        <dt class="col-sm-5 text-muted fw-normal">Valor total</dt>
                        <dd class="col-sm-7">
                            {{ formatCurrency(payment.amount) }}
                            <span v-if="payment.currency" class="text-muted small">{{ payment.currency }}</span>
                        </dd>

                        <dt class="col-sm-5 text-muted fw-normal">Referencia</dt>
                        <dd class="col-sm-7 font-monospace small">{{ payment.id }}</dd>

                        <template v-if="processedAt">
                            <dt class="col-sm-5 text-muted fw-normal">Fecha de pago</dt>
                            <dd class="col-sm-7">{{ formatTimestamp(processedAt) }}</dd>
                        </template>
                    </dl>
                </div>
            </div>

            <p v-if="isPending" class="text-muted small text-center mt-3">
                Esta página se actualizará automáticamente al recibir confirmación del servicio de pago.
            </p>
        </div>
    </Layout>
</template>
