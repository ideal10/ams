<script setup lang="ts">
import { inject } from 'vue';
import { Head } from '@inertiajs/vue3';
import type { Actions } from '@/shared/actions_plugin';

defineProps<{ title?: string }>();

const $actions = inject<Actions>('$actions');

function goToModuleIndex() {
    $actions?.topPostAction('goToModuleIndex');
}
</script>

<template>
    <main class="d-flex flex-nowrap">
        <Head :title="title ? `${title} - AMS` : 'FinancieroAMS'">
            <slot name="head"></slot>
        </Head>

        <slot></slot>
    </main>
</template>
