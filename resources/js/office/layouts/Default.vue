<script setup lang="ts">
import { onMounted, useTemplateRef } from 'vue';
import { Head } from '@inertiajs/vue3';
import { UiAppLayout, UiPageTitle } from '@ideal10/stylebook';
import { useAppName } from '@/shared/composables/useAppName';
import FlashMessages from '@/office/components/state/FlashMessages.vue';
import Navbar from '@/office/components/navbars/Navbar.vue';

/**
 * The frame of every Office page: the top bar with the module's menu, the
 * action bar (`actions` slot), the flash messages, the title and the page.
 * The page stays still and its content scrolls.
 *
 * `title` is the document title and, unless `showTitle` is off, the heading
 * of the page. A page that draws its own title (`UiFormPage`, `UiSearchPage`)
 * passes `:show-title="false"`.
 */
withDefaults(defineProps<{ title?: string; showTitle?: boolean }>(), { showTitle: true });

const appName = useAppName();
const frame = useTemplateRef<{ $el: HTMLElement }>('frame');

/** Inertia restores the scroll of the elements that carry `scroll-region`. */
onMounted(() => frame.value?.$el.querySelector('.ui-app__main')?.setAttribute('scroll-region', ''));
</script>

<template>
    <Head :title="title ? `${title} - ${appName}` : appName">
        <slot name="head"></slot>
    </Head>

    <UiAppLayout ref="frame" plain>
        <template #navbar>
            <Navbar></Navbar>
        </template>

        <template #toolbar>
            <slot name="actions"></slot>
        </template>

        <FlashMessages></FlashMessages>

        <UiPageTitle v-if="title && showTitle" :title="title"></UiPageTitle>

        <slot></slot>
    </UiAppLayout>
</template>
