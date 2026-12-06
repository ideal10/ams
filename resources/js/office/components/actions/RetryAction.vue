<script setup lang="ts">
withDefaults(defineProps<{
    label?: string;
    processing?: boolean;
    size?: 'sm' | 'md';
    variant?: 'primary' | 'secondary' | 'outline-primary' | 'outline-secondary';
}>(), {
    label: 'Reintentar',
    processing: false,
    size: 'sm',
    variant: 'outline-secondary',
});

defineEmits<{ retry: [] }>();
</script>

<template>
    <button
        type="button"
        :class="['btn', `btn-${size}`, `btn-${variant}`]"
        :disabled="processing"
        @click="$emit('retry')"
    >
        <span v-if="processing" class="spinner-border spinner-border-sm me-1" aria-hidden="true"></span>
        {{ label }}
    </button>
</template>
