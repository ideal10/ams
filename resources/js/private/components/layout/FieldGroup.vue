<script setup lang="ts">
defineProps<{ label: string; cols?: number }>();
</script>

<template>
    <div :class="`col-md-${cols ?? 6}`">
        <label class="field-label mb-1">{{ label }}</label>
        <div class="fw-medium"><slot /></div>
    </div>
</template>
