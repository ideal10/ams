<script setup lang="ts">
import { inject } from 'vue';
import { Link } from '@inertiajs/vue3';
import { useIsEmbedded } from '@/private/composables/useIsEmbedded';
import type { NavigationNode } from '@/private/types/Navigation';
import type { Actions } from '@/shared/actions_plugin';

/**
 * Navbar nodes rendered inside a dropdown menu. Bootstrap has no nested
 * dropdowns, so a group (when it lands in "Más" or "Menú") becomes a header
 * followed by its links.
 */
defineProps<{
    nodes: NavigationNode[],
    activeKey: string | null,
}>();

const isEmbedded = useIsEmbedded();
const $actions = inject<Actions>('$actions');

function runAction(node: NavigationNode) {
    if (node.action) {
        $actions?.topPostAction(node.action);
    }
}
</script>

<template>
    <template v-for="(node, index) in nodes" :key="`${node.key}-${index}`">
        <hr v-if="node.divider" class="dropdown-divider">

        <template v-else-if="node.children.length">
            <hr v-if="index > 0" class="dropdown-divider">
            <h6 class="dropdown-header px-1">{{ node.label }}</h6>
            <NavigationMenuEntries :nodes="node.children" :active-key="activeKey"></NavigationMenuEntries>
        </template>

        <template v-else-if="node.href">
            <button v-if="isEmbedded && node.action" type="button" class="dropdown-item px-1" @click="runAction(node)">{{ node.label }}</button>
            <Link
                v-else
                :href="node.href"
                class="dropdown-item px-1"
                :class="{ active: activeKey === node.key }"
            >{{ node.label }}</Link>
        </template>
    </template>
</template>
