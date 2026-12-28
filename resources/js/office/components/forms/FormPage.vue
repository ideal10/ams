<script setup lang="ts">
import Layout from '@/office/layouts/Default.vue';
import { type InertiaForm } from '@inertiajs/vue3';
import ActionButtons from '@/shared/components/ActionButtons.vue';
import type { Component } from 'vue';

/**
 * A Crear or Editar page: the layout with the action bar of a form (Nuevo,
 * Guardar, your `extra-actions`, Atrás). The form goes in the default slot;
 * for the stylebook's form page (`UiFormPage`: title, document card, panels)
 * pass `:show-title="false"` and let it draw its own title.
 */
withDefaults(defineProps<{
    title: string;
    // eslint-disable-next-line @typescript-eslint/no-explicit-any
    form?: InertiaForm<any>;
    /** Parent page to return to (the resource Index, or its record); no "Atrás" button without it. */
    backHref?: string;
    /** Create page URL of the resource ('Nuevo'), so users can start another record without going back to the listing. */
    createHref?: string;
    /** Route name of that create page, checked against the shared `auth.creatableRoutes`. */
    createRoute?: string;
    submitDisabled?: boolean;
    /** Leaves the title to the page (it draws its own). */
    showTitle?: boolean;
    layout?: Component;
}>(), {
    form: undefined,
    backHref: undefined,
    createHref: undefined,
    createRoute: undefined,
    submitDisabled: false,
    showTitle: true,
    layout: () => Layout,
});

defineEmits<{ submit: [] }>();
</script>

<template>
    <component :is="layout" :title="title" v-bind="showTitle ? {} : { showTitle: false }">
        <template #actions>
            <ActionButtons
                enable-submit
                disable-new-window
                disable-duplicate-window
                :create-href="createHref"
                :create-route="createRoute"
                :back-href="backHref"
                :submit-disabled="submitDisabled"
                :submit-loading="form?.processing"
                @submit="$emit('submit')"
            >
                <slot name="extra-actions"></slot>
            </ActionButtons>
        </template>

        <slot></slot>
    </component>
</template>
