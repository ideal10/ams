<script setup lang="ts">
export type SelectOption = { value: string | number; label: string };

withDefaults(defineProps<{
    id?: string;
    modelValue?: string | number | null;
    options: SelectOption[];
    placeholder?: string;
    error?: string;
    disabled?: boolean;
}>(), {
    modelValue: null,
    placeholder: '— Seleccionar —',
});

defineEmits<{ 'update:modelValue': [value: string | number | null] }>();
</script>

<template>
    <select
        :id="id"
        :class="['form-select', 'form-select-sm', error ? 'is-invalid' : '']"
        :value="modelValue ?? ''"
        :disabled="disabled"
        @change="$emit('update:modelValue', ($event.target as HTMLSelectElement).value || null)"
    >
        <option value="">{{ placeholder }}</option>
        <option v-for="opt in options" :key="opt.value" :value="opt.value">{{ opt.label }}</option>
    </select>
</template>
