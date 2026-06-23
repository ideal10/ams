<script setup lang="ts">
defineProps<{
    id: string;
    label: string;
    type?: string;
    required?: boolean;
    autofocus?: boolean;
}>();

const model = defineModel<string | null>();
</script>

<template>
    <div class="form-floating mb-3">
        <input
            :type="type ?? 'text'"
            :id
            :placeholder="label"
            :required
            :autofocus
            v-model="model"
            class="form-control"
        >
        <label :for="id"><slot>{{ label }}</slot></label>
    </div>
</template>
