<script setup lang="ts">
import { Head } from '@inertiajs/vue3';
import { useAppName } from '@/shared/composables/useAppName';
import FlashMessages from '@/shared/components/FlashMessages.vue';
import Navbar from '@/private/components/navbars/Navbar.vue';
import PrivateNavigation from '@/private/components/navbars/PrivateNavigation.vue';

const appName = useAppName();

defineProps<{ title?: string }>();
</script>

<template>
    <Head :title="title ? `${title} - ${appName}` : appName">
        <slot name="head"></slot>
    </Head>

    <main class="d-flex flex-column w-100 h-100 overflow-hidden">
        <Navbar>
            <template #nav>
                <slot name="nav">
                    <PrivateNavigation></PrivateNavigation>
                </slot>
            </template>
        </Navbar>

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
