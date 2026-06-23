<script setup lang="ts">
defineProps<{ label: string; cols?: number }>();
</script>

<template>
    <div :class="`col-md-${cols ?? 6}`">
        <label class="text-muted small">{{ label }}</label>
        <div class="fw-medium"><slot /></div>
    </div>
</template>
