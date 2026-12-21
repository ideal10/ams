<script setup lang="ts">
type Variant = 'processing' | 'succeeded' | 'declined' | 'error' | 'info' | 'warning';

defineProps<{ label: string; variant: Variant }>();

const variantClass: Record<Variant, string> = {
    processing: 'tw:border-amber-200 tw:bg-amber-50 tw:text-amber-800',
    succeeded: 'tw:border-emerald-200 tw:bg-emerald-50 tw:text-emerald-800',
    declined: 'tw:border-red-200 tw:bg-red-50 tw:text-red-700',
    error: 'tw:border-red-200 tw:bg-red-50 tw:text-red-700',
    info: 'tw:border-sky-200 tw:bg-sky-50 tw:text-sky-800',
    warning: 'tw:border-amber-200 tw:bg-amber-50 tw:text-amber-800',
};
</script>

<template>
    <span class="tw:inline-flex tw:items-center tw:rounded-lg tw:border tw:px-3 tw:py-1.5 tw:text-base tw:font-semibold" :class="variantClass[variant]">{{ label }}</span>
</template>
