<script setup lang="ts">
import StatusBadge from '@/private/components/status/StatusBadge.vue';
import type { BackgroundJobState } from '@/private/types/BackgroundJobState';

defineProps<{
    state?: BackgroundJobState;
}>();

const stateVariant: Record<BackgroundJobState, 'success' | 'danger' | 'warning' | 'secondary'> = {
    pending: 'secondary',
    processing: 'warning',
    completed: 'success',
    completed_with_errors: 'warning',
    failed: 'danger',
};

const stateLabel: Record<BackgroundJobState, string> = {
    pending: 'Pendiente',
    processing: 'Procesando',
    completed: 'Completado',
    completed_with_errors: 'Completado con errores',
    failed: 'Error',
};
</script>

<template>
    <StatusBadge :label="stateLabel[state ?? 'pending']" :variant="stateVariant[state ?? 'pending']"></StatusBadge>
</template>
