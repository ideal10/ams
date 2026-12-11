<script setup lang="ts">
defineProps<{ value?: string | null }>();
</script>

<template>
    <label class="field-label">
        <template v-if="value">{{ value }}</template>
        <slot v-else />
    </label>
</template>
