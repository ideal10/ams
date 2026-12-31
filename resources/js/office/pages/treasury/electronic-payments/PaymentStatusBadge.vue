<script setup lang="ts">
import { computed } from 'vue';
import StatusBadge from '@/office/components/status/StatusBadge.vue';
import type { TransactionStatus } from '@/office/types/treasury/ElectronicPayment';

const props = defineProps<{ status: TransactionStatus; label: string }>();

const variants = {
    created: 'secondary',
    processing: 'warning',
    awaiting_payment: 'warning',
    succeeded: 'success',
    declined: 'danger',
    error: 'danger',
    cancelled: 'secondary',
    expired: 'secondary',
} as const;

const variant = computed(() => variants[props.status]);
</script>

<template>
    <StatusBadge :label :variant></StatusBadge>
</template>
