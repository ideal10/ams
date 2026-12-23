<script setup lang="ts">
import { ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiButton } from '@ideal10/stylebook';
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
        <UiButton size="sm" icon="chevron-left" icon-only :disabled="neighbors.previous === null" :title="previousTitle" :label="previousTitle" @click="go(neighbors.previous)"></UiButton>
        <input
            v-model="typed" type="text" :aria-label="label" title="Escriba un código y pulse Enter para abrirlo"
            class="h-6 w-20 rounded-control border border-line bg-surface px-2 text-center text-copy focus:border-primary focus:outline-none" @change="go(typed)"
        >
        <UiButton size="sm" icon="chevron-right" icon-only :disabled="neighbors.next === null" :title="nextTitle" :label="nextTitle" @click="go(neighbors.next)"></UiButton>
    </span>
</template>
