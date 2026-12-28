<script setup lang="ts">
import { UiButton } from '@ideal10/stylebook';
import { useCreatableRoute } from '@/shared/composables/useCreatableRoute';

/**
 * "Nuevo" shortcut of the action bar on show, edit and create pages: opens the
 * create page of the record's resource without going back to the listing.
 * Hidden when the server shared the creatable routes and this one is not among
 * them (Office permissions); portals that share none (Admin) always show it.
 */
const props = defineProps<{
    /** URL of the create page, generated with Wayfinder (`create(property).url`). */
    href: string;
    /**
     * Named route of the create page, e.g. `office.treasury.properties.invoices.create`.
     * Only used as the permission key matched against `auth.creatableRoutes`.
     */
    routeName: string;
}>();

const isCreatable = useCreatableRoute();
</script>

<template>
    <UiButton v-if="isCreatable(props.routeName)" :href="href" icon-end="add" title="Nuevo (Alt+N)">Nuevo</UiButton>
</template>
