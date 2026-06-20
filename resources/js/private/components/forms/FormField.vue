<script setup lang="ts">
withDefaults(defineProps<{
    id: string;
    label: string;
    error?: string;
    hint?: string;
    required?: boolean;
    span?: number;
}>(), {
    span: 1,
});
</script>

<template>
    <div :class="['col', span > 1 ? `col-md-${Math.min(span * 4, 12)}` : '']">
        <label class="form-label form-label-sm mb-1" :for="id">
            {{ label }}
            <span v-if="required" class="text-danger ms-1" aria-hidden="true">*</span>
        </label>

        <slot></slot>

        <div v-if="error" class="invalid-feedback d-block">{{ error }}</div>
        <div v-else-if="hint" class="form-text">{{ hint }}</div>
    </div>
</template>
