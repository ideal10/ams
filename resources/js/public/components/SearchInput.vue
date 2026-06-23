<script setup lang="ts">
defineProps<{ id: string; label: string; helpText?: string; cols?: number }>();
const model = defineModel<string | null | undefined>();
</script>

<template>
    <div :class="cols ? `col-md-${cols}` : undefined">
        <label class="col-form-label-sm" :for="id">{{ label }}</label>
        <input
            class="form-control form-control-sm"
            type="text"
            :id
            v-model="model"
        >
        <div v-if="helpText" class="form-text">{{ helpText }}</div>
    </div>
</template>
