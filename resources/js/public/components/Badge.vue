<script setup lang="ts">
type Variant = 'primary' | 'secondary' | 'success' | 'danger' | 'warning' | 'info';

defineProps<{ label: string; variant?: Variant }>();
</script>

<template>
    <span class="badge" :class="`bg-${variant ?? 'secondary'}`">{{ label }}</span>
</template>
