<script setup lang="ts">
defineProps<{
    id?: string;
    label: string;
    modelValue?: boolean;
    error?: string;
    disabled?: boolean;
}>();

defineEmits<{ 'update:modelValue': [value: boolean] }>();
</script>

<template>
    <div :class="['form-check', error ? 'is-invalid' : '']">
        <input
            :id="id"
            type="checkbox"
            class="form-check-input"
            :checked="modelValue"
            :disabled="disabled"
            :class="error ? 'is-invalid' : ''"
            @change="$emit('update:modelValue', ($event.target as HTMLInputElement).checked)"
        >
        <label class="form-check-label" :for="id">{{ label }}</label>
        <div v-if="error" class="invalid-feedback d-block">{{ error }}</div>
    </div>
</template>
