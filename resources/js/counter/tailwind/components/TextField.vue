<script setup lang="ts">
defineProps<{
    id: string;
    label: string;
    type?: string;
    error?: string;
    required?: boolean;
    autofocus?: boolean;
    autocomplete?: string;
}>();

const model = defineModel<string | null>();
</script>

<template>
    <div>
        <label :for="id" class="tw:mb-1 tw:block tw:text-sm tw:font-medium tw:text-slate-700">{{ label }}</label>
        <input
            :id
            v-model="model"
            :type="type ?? 'text'"
            :required
            :autofocus
            :autocomplete
            :aria-invalid="Boolean(error)"
            class="ct-input"
            :class="{ 'ct-input-invalid': error }"
        >
        <p v-if="error" class="ct-field-error">{{ error }}</p>
    </div>
</template>
