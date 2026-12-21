<script setup lang="ts">
type Variant = 'danger' | 'warning' | 'info' | 'secondary' | 'success';

defineProps<{ message?: string; variant?: Variant }>();

const variantClass: Record<Variant, string> = {
    danger: 'tw:border-red-200 tw:bg-red-50 tw:text-red-800',
    warning: 'tw:border-amber-200 tw:bg-amber-50 tw:text-amber-900',
    info: 'tw:border-sky-200 tw:bg-sky-50 tw:text-sky-900',
    secondary: 'tw:border-slate-200 tw:bg-slate-50 tw:text-slate-700',
    success: 'tw:border-emerald-200 tw:bg-emerald-50 tw:text-emerald-900',
};
</script>

<template>
    <div class="tw:mb-3 tw:rounded-lg tw:border tw:px-4 tw:py-3 tw:text-sm" :class="variantClass[variant ?? 'info']" role="alert">
        <slot>{{ message }}</slot>
    </div>
</template>
