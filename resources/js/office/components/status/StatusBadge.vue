<script setup lang="ts">
withDefaults(defineProps<{
    label: string;
    variant?: 'success' | 'danger' | 'warning' | 'secondary' | 'info' | 'primary';
    pill?: boolean;
}>(), {
    variant: 'secondary',
    pill: true,
});
</script>

<template>
    <span :class="['badge', `text-bg-${variant}`, pill ? 'rounded-pill' : '']">
        {{ label }}
    </span>
</template>
