<script setup lang="ts">
import { computed } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';

/**
 * "Nuevo" shortcut of the action bar on show, edit and create pages: opens the
 * create page of the record's resource without going back to the listing.
 * Hidden when the server shared the creatable routes and this one is not among
 * them (Office permissions); portals that share none (Admin) always show it.
 */
const props = defineProps<{
    /** Named route of the create page, e.g. `office.treasury.invoices.create`. */
    routeName: string;
    /** Route parameters the create page needs (a property id, `{ property, agreement }`…). */
    params?: string | number | Record<string, string | number>;
}>();

const page = usePage<{ auth?: { creatableRoutes?: string[] } }>();

const visible = computed(() => {
    const creatable = page.props.auth?.creatableRoutes;

    return creatable === undefined || creatable.includes(props.routeName);
});

const href = computed(() => route(props.routeName, props.params));
</script>

<template>
    <Link v-if="visible" class="btn btn-action" :href="href">
        <span>Nuevo</span>
        <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 -960 960 960"><path d="M440-440H200v-80h240v-240h80v240h240v80H520v240h-80v-240Z"></path></svg>
    </Link>
</template>
