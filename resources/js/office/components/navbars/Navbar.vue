<script setup lang="ts">
import { computed, ref } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { UiModuleNav, type UiSidebarItem } from '@ideal10/stylebook';
import { useAppName } from '@/shared/composables/useAppName';
import { stylebookIcon } from '@/shared/stylebookIcon';
import { useIsEmbedded } from '@/office/composables/useIsEmbedded';
import { navigationLeaves, useActiveNavigation } from '@/office/composables/useActiveNavigation';
import NavigationSearch from '@/office/components/navbars/NavigationSearch.vue';
import type { NavigationNode } from '@/office/types/Navigation';
import type { OfficePageProps } from '@/office/types/OfficePageProps';

/**
 * The top bar of the Office: the product, the module menu, the entries of the
 * current module (the ones that do not fit go into "Más"), the shortcut search
 * (Ctrl+K) and the user. Inside Financiero it is the compact one, with the
 * entries and the search only.
 */
const appName = useAppName();
const page = usePage<OfficePageProps>();
const isEmbedded = useIsEmbedded();

const nodes = computed<NavigationNode[]>(() => page.props.navigation?.items ?? []);
const { activeKey } = useActiveNavigation(nodes);

/** A divider has no label: the menu passes `divider` on to its dropdown, which draws a line. */
function toMenu(list: NavigationNode[]): UiSidebarItem[] {
    return list.map(node => node.divider
        ? ({ divider: true } as unknown as UiSidebarItem)
        : { key: node.key, label: node.label ?? '', href: node.href ?? undefined, children: toMenu(node.children) });
}

const items = computed(() => toMenu(nodes.value.filter(node => !node.divider)));
const activeHref = computed(() => navigationLeaves(nodes.value).find(node => node.key === activeKey.value)?.href ?? '');

const modules = computed(() => (page.props.navigation?.modules ?? []).map(module => ({
    key: module.key,
    label: module.label,
    href: module.href,
    icon: stylebookIcon(module.icon, 'grid'),
})));

const isSearching = ref(false);
</script>

<template>
    <UiModuleNav
        :product="appName"
        mark="A"
        home-href="/office"
        :modules="modules"
        :module="page.props.navigation?.module?.key ?? ''"
        :items="items"
        :active="activeHref"
        :user="page.props.auth.user?.name ? { name: page.props.auth.user.name } : null"
        :searchable="Boolean(page.props.navigationIndex?.length)"
        :compact="isEmbedded"
        @search="isSearching = true"
        @logout="router.post('/office/logout')"
    ></UiModuleNav>

    <NavigationSearch v-model="isSearching"></NavigationSearch>
</template>
