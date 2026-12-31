<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue';
import Layout from '@/counter/layouts/Default.vue';
import PageContainer from '@/counter/components/PageContainer.vue';
import AppCard from '@/counter/components/AppCard.vue';
import BackLink from '@/counter/components/BackLink.vue';
import StatusBadge from '@/counter/components/StatusBadge.vue';
import LoadingSpinner from '@/counter/components/LoadingSpinner.vue';
import DetailList from '@/counter/components/DetailList.vue';
import DetailItem from '@/counter/components/DetailItem.vue';
import { index } from '@/actions/App/Counter/Http/Controllers/Page/PropertyTaxController';
import { formatCurrency, formatTimestamp } from '@/counter/formatting';
import type { Property } from '@/office/types/treasury/Property';

type PaymentStatus = 'created' | 'processing' | 'awaiting_payment' | 'succeeded' | 'declined' | 'error' | 'cancelled' | 'expired';

type Payment = {
    id: string;
    status: PaymentStatus;
    amount: string;
    currency: string | null;
    processed_at: string | null;
    years: number[];
};

type PaymentStatusEvent = { status: PaymentStatus; processed_at: string | null };

const props = defineProps<{
    property: Pick<Property, 'registration_number' | 'cadastral_code'> | null;
    payment: Payment;
}>();

const status = ref<PaymentStatus>(props.payment.status as PaymentStatus);
const processedAt = ref<string | null>(props.payment.processed_at);

const statusLabel: Record<PaymentStatus, string> = {
    created: 'Pendiente',
    processing: 'Pendiente',
    awaiting_payment: 'Pendiente',
    succeeded: 'Aprobado',
    declined: 'Rechazado',
    error: 'Error',
    cancelled: 'Cancelado',
    expired: 'Vencido',
};

const statusVariant = {
    created: 'processing',
    processing: 'processing',
    awaiting_payment: 'processing',
    succeeded: 'succeeded',
    declined: 'declined',
    error: 'error',
    cancelled: 'warning',
    expired: 'warning',
} as const;

const isPending = computed(() => statusVariant[status.value] === 'processing');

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
        <PageContainer narrow>
            <div class="mb-4">
                <BackLink :href="index.url({ query: { search: property?.cadastral_code } })">Volver a la consulta</BackLink>
            </div>

            <AppCard>
                <h1 class="h4 fw-semibold mb-1">Resultado del pago</h1>
                <p v-if="property" class="text-muted small mb-4">
                    Matrícula: {{ property.registration_number ?? 'N/A' }} —
                    Cédula catastral: {{ property.cadastral_code }}
                </p>

                <div class="d-flex align-items-center gap-3 mb-4">
                    <StatusBadge :variant="statusVariant[status]" :label="statusLabel[status]" />

                    <LoadingSpinner v-if="isPending" label="Esperando confirmación de pago…" />
                </div>

                <DetailList>
                    <DetailItem label="Vigencias">
                        {{ payment.years.length > 0 ? payment.years.join(', ') : '—' }}
                    </DetailItem>

                    <DetailItem label="Valor total">
                        {{ formatCurrency(Number(payment.amount)) }}
                        <span v-if="payment.currency" class="text-muted small">{{ payment.currency }}</span>
                    </DetailItem>

                    <DetailItem label="Referencia">
                        <span class="font-monospace small">{{ payment.id }}</span>
                    </DetailItem>

                    <DetailItem v-if="processedAt" label="Fecha de pago">
                        {{ formatTimestamp(processedAt) }}
                    </DetailItem>
                </DetailList>
            </AppCard>

            <p v-if="isPending" class="text-muted small text-center mt-3">
                Esta página se actualizará automáticamente al recibir confirmación del servicio de pago.
            </p>
        </PageContainer>
    </Layout>
</template>
