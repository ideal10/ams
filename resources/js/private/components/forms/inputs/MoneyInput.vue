<script setup lang="ts">
withDefaults(defineProps<{
    id?: string;
    modelValue?: number | null;
    currency?: string;
    placeholder?: string;
    error?: string;
    disabled?: boolean;
    readonly?: boolean;
    min?: number;
}>(), {
    modelValue: null,
    currency: 'COP',
    min: 0,
});

defineEmits<{ 'update:modelValue': [value: number | null] }>();
</script>

<template>
    <div class="input-group input-group-sm">
        <span class="input-group-text">{{ currency }}</span>
        <input
            :id="id"
            type="number"
            :class="['form-control', error ? 'is-invalid' : '']"
            :value="modelValue ?? ''"
            :placeholder="placeholder"
            :disabled="disabled"
            :readonly="readonly"
            :min="min"
            step="1"
            @input="$emit('update:modelValue', ($event.target as HTMLInputElement).value !== '' ? Number(($event.target as HTMLInputElement).value) : null)"
        >
    </div>
</template>
