<script setup lang="ts">
import { computed, inject } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useIsEmbedded } from '@/private/composables/useIsEmbedded';
import type { NavigationNode } from '@/private/types/Navigation';
import type { PrivatePageProps } from '@/private/types/PrivatePageProps';
import type { Actions } from '@/shared/actions_plugin';

const page = usePage<PrivatePageProps>();
const isEmbedded = useIsEmbedded();
const $actions = inject<Actions>('$actions');

const nodes = computed(() => page.props.navigation ?? []);

function leaves(list: NavigationNode[]): NavigationNode[] {
    return list.flatMap(node => (node.children.length ? leaves(node.children) : node.href ? [node] : []));
}

function matchesPattern(path: string, pattern: string): boolean {
    const escaped = pattern.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '[^/]+');

    return new RegExp(`^${escaped}$`).test(path);
}

/**
 * The most specific link wins, so "Inicio" (/private/treasury) is not
 * highlighted on every page below it. A link with a query string (the
 * property picker used by the debugging menu) only beats a plain link to the
 * same path when the page carries the same query.
 */
const activeKey = computed(() => {
    const [path, queryString = ''] = page.url.split('?');
    const pageQuery = new URLSearchParams(queryString);

    // Pages a link explicitly claims (e.g. a per-record page it leads to) win outright.
    const claimed = leaves(nodes.value).find(node => (node.active_paths ?? []).some(pattern => matchesPattern(path, pattern)));

    if (claimed) {
        return claimed.key;
    }

    const scored = leaves(nodes.value)
        .map(node => {
            const [href, nodeQueryString = ''] = (node.href ?? '').split('?');
            const nodeQuery = new URLSearchParams(nodeQueryString);
            const queryMatches = [...nodeQuery].every(([key, value]) => pageQuery.get(key) === value);

            return { node, href, queryMatches, specificity: [...nodeQuery].length };
        })
        .filter(({ href, queryMatches }) => queryMatches && (path === href || path.startsWith(`${href}/`)))
        .sort((a, b) => b.href.length - a.href.length || b.specificity - a.specificity);

    return scored[0]?.node.key ?? null;
});

function isGroupActive(node: NavigationNode): boolean {
    return leaves(node.children).some(child => child.key === activeKey.value);
}

function runAction(node: NavigationNode) {
    if (node.action) {
        $actions?.topPostAction(node.action);
    }
}
</script>

<template>
    <template v-for="node in nodes" :key="node.key">
        <li v-if="node.children.length" class="nav-item dropdown">
            <button
                type="button"
                class="priv-nav-btn dropdown-toggle"
                :class="{ active: isGroupActive(node) }"
                data-bs-toggle="dropdown"
                aria-expanded="false"
            >
                {{ node.label }}
            </button>

            <div class="dropdown-menu p-2">
                <template v-for="(child, index) in node.children" :key="`${child.key}-${index}`">
                    <hr v-if="child.divider" class="dropdown-divider">
                    <Link
                        v-else-if="child.href"
                        :href="child.href"
                        class="dropdown-item px-1"
                        :class="{ active: activeKey === child.key }"
                    >{{ child.label }}</Link>
                </template>
            </div>
        </li>

        <li v-else-if="node.href" class="nav-item">
            <button v-if="isEmbedded && node.action" type="button" class="priv-nav-link" @click="runAction(node)">{{ node.label }}</button>
            <Link v-else :href="node.href" class="priv-nav-link" :class="{ active: activeKey === node.key }">{{ node.label }}</Link>
        </li>
    </template>
</template>
