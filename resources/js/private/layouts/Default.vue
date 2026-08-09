<script setup lang="ts">
import { inject } from 'vue';
import { Head } from '@inertiajs/vue3';
import { useAppName } from '@/shared/composables/useAppName';
import { useIsEmbedded } from '@/private/composables/useIsEmbedded';
import FlashMessages from '@/shared/components/FlashMessages.vue';
import TreasuryNav from '@/private/components/navbars/Treasury.vue';
import type { Actions } from '@/shared/actions_plugin';

const appName = useAppName();
const isEmbedded = useIsEmbedded();

defineProps<{ title?: string }>();

const $actions = inject<Actions>('$actions');

function goToModuleIndex() {
    $actions?.topPostAction('goToModuleIndex');
}
</script>

<template>
    <Head :title="title ? `${title} - ${appName}` : appName">
        <slot name="head"></slot>
    </Head>

    <main class="d-flex flex-column w-100 h-100 overflow-hidden">
        <TreasuryNav v-if="!isEmbedded"></TreasuryNav>

        <section id="actions" class="p-2">
            <slot name="actions"></slot>
        </section>

        <section id="alerts" class="px-2">
            <FlashMessages></FlashMessages>
        </section>

        <section id="content" class="overflow-x-hidden overflow-y-auto" scroll-region="">
            <h1 v-if="title" class="org-title">{{ title }}</h1>

            <div class="px-3 pb-3">
                <slot></slot>
            </div>
        </section>
    </main>
</template>
