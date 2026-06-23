<script setup lang="ts">
import { ref, computed, onMounted, onUnmounted } from 'vue';
import Layout from '@/public/layouts/Default.vue';
import PageContainer from '@/public/components/PageContainer.vue';
import AppCard from '@/public/components/AppCard.vue';
import BackLink from '@/public/components/BackLink.vue';
import StatusBadge from '@/public/components/StatusBadge.vue';
import LoadingSpinner from '@/public/components/LoadingSpinner.vue';
import DetailList from '@/public/components/DetailList.vue';
import DetailItem from '@/public/components/DetailItem.vue';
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
        <PageContainer narrow>
            <div class="mb-4">
                <BackLink :href="show(property.id as string).url">Volver al predio</BackLink>
            </div>

            <AppCard>
                <h1 class="h4 fw-semibold mb-1">Resultado del pago</h1>
                <p class="text-muted small mb-4">
                    Matrícula: {{ property.registration_number ?? 'N/A' }} —
                    Cédula catastral: {{ property.cadastral_code }}
                </p>

                <div class="d-flex align-items-center gap-3 mb-4">
                    <StatusBadge :variant="status" :label="statusLabel[status]" />

                    <LoadingSpinner v-if="isPending" label="Esperando confirmación de pago…" />
                </div>

                <DetailList>
                    <DetailItem label="Vigencias">
                        {{ payment.years.length > 0 ? payment.years.join(', ') : '—' }}
                    </DetailItem>

                    <DetailItem label="Valor total">
                        {{ formatCurrency(payment.amount) }}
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
