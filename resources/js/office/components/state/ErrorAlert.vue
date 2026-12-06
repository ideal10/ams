<script setup lang="ts">
withDefaults(defineProps<{
    title?: string;
    message?: string;
    dismissible?: boolean;
}>(), {
    title: 'Ocurrió un error',
    dismissible: true,
});

const visible = defineModel<boolean>({ default: true });
</script>

<template>
    <div v-if="visible" class="alert alert-danger d-flex align-items-start" :class="{ 'alert-dismissible': dismissible }" role="alert">
        <div class="flex-grow-1">
            <strong>{{ title }}</strong>
            <p v-if="message" class="mb-0 mt-1 small">{{ message }}</p>
            <slot></slot>
        </div>

        <button v-if="dismissible" type="button" class="btn-close" aria-label="Cerrar" @click="visible = false"></button>
    </div>
</template>
