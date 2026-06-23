<script setup lang="ts">
defineProps<{ label?: string }>();
</script>

<template>
    <span class="d-flex align-items-center gap-2">
        <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
        <span v-if="label" class="text-muted small">{{ label }}</span>
    </span>
</template>
