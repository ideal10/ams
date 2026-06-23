<script setup lang="ts">
defineProps<{ label: string; pending?: boolean; disabled?: boolean }>();
defineEmits<{ click: [] }>();
</script>

<template>
    <button
        type="button"
        class="btn btn-outline-success"
        :disabled="disabled || pending"
        @click="$emit('click')"
    >
        <span v-if="pending" class="spinner-border spinner-border-sm me-1" role="status" aria-hidden="true"></span>
        {{ pending ? 'Procesando…' : label }}
    </button>
</template>
