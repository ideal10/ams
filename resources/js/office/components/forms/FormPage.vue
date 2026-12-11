<script setup lang="ts">
import Layout from '@/office/layouts/Default.vue';
import { Link, type InertiaForm } from '@inertiajs/vue3';
import NewRecordLink from '@/shared/components/NewRecordLink.vue';
import type { Component } from 'vue';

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
    layout?: Component;
}>(), {
    form: undefined,
    backHref: undefined,
    createHref: undefined,
    createRoute: undefined,
    submitDisabled: false,
    layout: () => Layout,
});

defineEmits<{ submit: [] }>();
</script>

<template>
    <component :is="layout" :title="title">
        <template #actions>
            <div class="d-flex gap-2 group-btn">
                <NewRecordLink v-if="createHref && createRoute" :href="createHref" :route-name="createRoute"></NewRecordLink>

                <button
                    class="btn btn-action"
                    type="button"
                    :disabled="form?.processing || submitDisabled"
                    @click="$emit('submit')"
                >
                    <span v-if="form?.processing" class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                    <span>Guardar</span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M840-680v480q0 33-23.5 56.5T760-120H200q-33 0-56.5-23.5T120-200v-560q0-33 23.5-56.5T200-840h480l160 160Zm-80 34L646-760H200v560h560v-446ZM480-240q50 0 85-35t35-85q0-50-35-85t-85-35q-50 0-85 35t-35 85q0 50 35 85t85 35ZM240-560h360v-160H240v160Zm-40-86v446-560 114Z"></path></svg>
                </button>

                <slot name="extra-actions"></slot>

                <Link v-if="backHref" class="btn btn-action" :href="backHref">
                    <span>Atrás</span>
                    <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M760-200v-160q0-50-35-85t-85-35H273l144 144-57 56-240-240 240-240 57 56-144 144h367q83 0 141.5 58.5T840-360v160h-80Z"></path></svg>
                </Link>
            </div>
        </template>

        <slot></slot>
    </component>
</template>
