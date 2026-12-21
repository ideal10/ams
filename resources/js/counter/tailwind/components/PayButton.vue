<script setup lang="ts">
defineProps<{ label: string; pending?: boolean; disabled?: boolean }>();
defineEmits<{ click: [] }>();
</script>

<template>
    <button
        type="button"
        class="ct-btn ct-btn-primary"
        :disabled="disabled || pending"
        @click="$emit('click')"
    >
        <span v-if="pending" class="tw:inline-block tw:size-4 tw:animate-spin tw:rounded-full tw:border-2 tw:border-white tw:border-t-transparent" role="status" aria-hidden="true"></span>
        <i v-else class="bi bi-credit-card"></i>
        {{ pending ? 'Procesando…' : label }}
    </button>
</template>
