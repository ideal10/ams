<script setup lang="ts">
import { computed, markRaw } from 'vue';
import { UiFileInput } from '@ideal10/stylebook';
import { useMessages } from '@/office/composables/useMessages';

/** The files about to be sent with a form. */
const props = defineProps<{ maxUploads?: number }>();
const files = defineModel<File[]>({ required: true });

const messages = useMessages();

/** The files the stylebook's input gives, kept up to the limit. */
const picked = computed<File[]>({
    get: () => files.value,
    set: (list) => (list.length < files.value.length ? (files.value = list) : add(list.filter((file) => !files.value.includes(file)))),
});

function add(list: File[]) {
    const limit = props.maxUploads ?? 20;
    const all = [...files.value, ...list.map((file) => markRaw(file))];
    if (all.length > limit) {
        messages.alert(`Se agregan hasta ${limit} archivos a la vez.`);
    }
    files.value = all.slice(0, limit);
}
</script>

<template>
    <UiFileInput v-model="picked" multiple placeholder="Clic para elegir los archivos, o arrástrelos aquí" hint="Se suben al guardar"></UiFileInput>
</template>
