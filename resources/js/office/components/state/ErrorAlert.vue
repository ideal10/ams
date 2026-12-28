<script setup lang="ts">
import { UiAlert } from '@ideal10/stylebook';

/** A dismissible red note; `v-model` says whether it shows. */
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
    <UiAlert v-if="visible" tone="danger" :title="title" :dismissible="dismissible" @close="visible = false">
        <p v-if="message">{{ message }}</p>
        <slot></slot>
    </UiAlert>
</template>
