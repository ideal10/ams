<script setup lang="ts">
import { ref, watch } from 'vue';
import { Head } from '@inertiajs/vue3';
import { UiAppLayout, UiLoading, UiPageTitle } from '@ideal10/stylebook';
import { useAppName } from '@/shared/composables/useAppName';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import FlashMessages from '@/office/components/state/FlashMessages.vue';
import Navbar from '@/office/components/navbars/Navbar.vue';
import DmMessages from '@/office/components/document-management/DmMessages.vue';
import { pendingRequests } from '@/office/composables/useArchiveRequest';

/**
 * The document management screens: the Office frame (top bar, action bar,
 * title and page), plus the questions and answers drawn over the page
 * (`DmMessages`) and the loading of the archive requests.
 *
 * The toolbar carries only the buttons every screen has. What can be done
 * with the open document goes in the page.
 */
defineProps<{
    title: string;
    createHref?: string;
    createRoute?: string;
    searchHref?: string;
    backHref?: string;
    /** Shows "Nuevo" as a button that emits `create`, for a screen that creates in a window. */
    enableCreate?: boolean;
    /** Shows "Guardar". */
    enableSubmit?: boolean;
    enablePdfExport?: boolean;
    enableExcelExport?: boolean;
}>();

defineEmits<{ create: []; submit: []; pdfExport: []; excelExport: [] }>();

const appName = useAppName();

/** An answer quicker than this does not show the loading, so it does not flicker. */
const LOADING_DELAY = 150;
const isLoading = ref(false);
let timer: ReturnType<typeof setTimeout> | undefined;

watch(pendingRequests, (count) => {
    clearTimeout(timer);
    timer = setTimeout(() => (isLoading.value = pendingRequests.value > 0), count > 0 ? LOADING_DELAY : 0);
});
</script>

<template>
    <Head :title="`${title} - ${appName}`"></Head>

    <UiAppLayout plain>
        <template #navbar>
            <Navbar></Navbar>
        </template>

        <template #toolbar>
            <ActionButtons
                :create-href="createHref" :create-route="createRoute" :search-href="searchHref" :back-href="backHref" :enable-create="enableCreate" :enable-submit="enableSubmit"
                :enable-pdf-export="enablePdfExport" :enable-excel-export="enableExcelExport" @create="$emit('create')" @submit="$emit('submit')" @pdf-export="$emit('pdfExport')" @excel-export="$emit('excelExport')"
            ></ActionButtons>
        </template>

        <FlashMessages></FlashMessages>

        <UiPageTitle :title="title"></UiPageTitle>

        <slot></slot>

        <slot name="dialogs"></slot>
        <DmMessages></DmMessages>
        <UiLoading :active="isLoading"></UiLoading>
    </UiAppLayout>
</template>
