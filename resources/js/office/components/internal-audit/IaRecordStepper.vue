<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiButton, UiInput } from '@ideal10/stylebook';
import { useMessages } from '@/office/composables/useMessages';
import type { Neighbors } from '@/office/types/documentManagement';

/** The open record between the ones before and after it; typing another and Enter opens it. */
const props = defineProps<{ current: number | string; neighbors: Neighbors; urlFor: (key: number | string) => string; previousTitle: string; nextTitle: string; label: string }>();

const messages = useMessages();
const typed = ref(String(props.current));

function go(key: number | string | null) {
    const target = String(key ?? '').trim();
    typed.value = String(props.current);
    if (target === '' || target === String(props.current)) {
        return;
    }
    router.visit(props.urlFor(target), {
        onHttpException: () => {
            messages.alert(`No existe un registro con el código ${target}, o no lo puede abrir.`);

            return false;
        },
    });
}
</script>

<template>
    <span class="inline-flex items-center gap-1">
        <UiButton icon="chevron-left" icon-only size="sm" :title="previousTitle" :label="previousTitle" :disabled="neighbors.previous === null" @click="go(neighbors.previous)"></UiButton>
        <UiInput v-model="typed" class="w-24" :aria-label="label" title="Escriba un código y pulse Enter para abrirlo" @change="go(typed)"></UiInput>
        <UiButton icon="chevron-right" icon-only size="sm" :title="nextTitle" :label="nextTitle" :disabled="neighbors.next === null" @click="go(neighbors.next)"></UiButton>
    </span>
</template>
