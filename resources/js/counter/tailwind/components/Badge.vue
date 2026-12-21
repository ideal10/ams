<script setup lang="ts">
type Variant = 'primary' | 'secondary' | 'success' | 'danger' | 'warning' | 'info';

defineProps<{ label: string; variant?: Variant }>();

const variantClass: Record<Variant, string> = {
    primary: 'tw:border-sky-200 tw:bg-sky-50 tw:text-sky-800',
    secondary: 'tw:border-slate-200 tw:bg-slate-50 tw:text-slate-700',
    success: 'tw:border-emerald-200 tw:bg-emerald-50 tw:text-emerald-800',
    danger: 'tw:border-red-200 tw:bg-red-50 tw:text-red-700',
    warning: 'tw:border-amber-200 tw:bg-amber-50 tw:text-amber-800',
    info: 'tw:border-cyan-200 tw:bg-cyan-50 tw:text-cyan-800',
};
</script>

<template>
    <span class="tw:inline-flex tw:items-center tw:rounded-md tw:border tw:px-2 tw:py-0.5 tw:text-xs tw:font-semibold" :class="variantClass[variant ?? 'secondary']">{{ label }}</span>
</template>
