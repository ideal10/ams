<script setup lang="ts">
type Variant = 'processing' | 'succeeded' | 'declined' | 'error' | 'info' | 'warning';

defineProps<{ label: string; variant: Variant }>();

const variantClass: Record<Variant, string> = {
    processing: 'bg-warning text-dark',
    succeeded: 'bg-success',
    declined: 'bg-danger',
    error: 'bg-danger',
    info: 'bg-info text-dark',
    warning: 'bg-warning text-dark',
};
</script>

<template>
    <span class="badge fs-6 px-3 py-2" :class="variantClass[variant]">{{ label }}</span>
</template>
