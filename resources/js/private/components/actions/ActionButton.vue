<script setup lang="ts">
withDefaults(defineProps<{
    label: string;
    icon?: string;
    variant?: 'primary' | 'secondary' | 'danger' | 'success' | 'warning' | 'outline-secondary' | 'outline-danger';
    size?: 'sm' | 'md';
    disabled?: boolean;
    loading?: boolean;
    type?: 'button' | 'submit';
}>(), {
    variant: 'outline-secondary',
    size: 'sm',
    type: 'button',
});

defineEmits<{ click: [] }>();
</script>

<template>
    <button
        :type="type"
        :class="['btn', `btn-${size}`, `btn-${variant}`]"
        :disabled="disabled || loading"
        @click="$emit('click')"
    >
        <span v-if="loading" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
        <i v-else-if="icon" :class="['bi', icon, label ? 'me-1' : '']"></i>
        {{ label }}
    </button>
</template>
