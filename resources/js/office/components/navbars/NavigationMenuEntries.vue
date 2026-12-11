<script setup lang="ts">
import { Link } from '@inertiajs/vue3';
import type { NavigationNode } from '@/office/types/Navigation';

/**
 * Navbar nodes rendered inside a dropdown menu. Bootstrap has no nested
 * dropdowns, so a group (when it lands in "Más" or "Menú") becomes a header
 * followed by its links.
 */
defineProps<{
    nodes: NavigationNode[],
    activeKey: string | null,
}>();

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
            <Link
                :href="node.href"
                class="dropdown-item px-1"
                :class="{ active: activeKey === node.key }"
            >{{ node.label }}</Link>
        </template>
    </template>
</template>
