import { computed, type Ref } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { NavigationNode } from '@/private/types/Navigation';

export function navigationLeaves(list: NavigationNode[]): NavigationNode[] {
    return list.flatMap(node => (node.children.length ? navigationLeaves(node.children) : node.href ? [node] : []));
}

function matchesPattern(path: string, pattern: string): boolean {
    const escaped = pattern.replace(/[.+?^${}()|[\]\\]/g, '\\$&').replace(/\*/g, '[^/]+');

    return new RegExp(`^${escaped}$`).test(path);
}

/**
 * Which link of the navbar is the current page. The most specific link
 * wins, so "Inicio" (/private/treasury) is not highlighted on every page
 * below it. A link with a query string (the property picker used by the
 * debugging menu) only beats a plain link to the same path when the page
 * carries the same query.
 */
export function useActiveNavigation(nodes: Ref<NavigationNode[]>) {
    const page = usePage();

    const activeKey = computed(() => {
        const [path, queryString = ''] = page.url.split('?');
        const pageQuery = new URLSearchParams(queryString);
        const leaves = navigationLeaves(nodes.value);

        // Pages a link explicitly claims (e.g. a per-record page it leads to) win outright.
        const claimed = leaves.find(node => (node.active_paths ?? []).some(pattern => matchesPattern(path, pattern)));

        if (claimed) {
            return claimed.key;
        }

        const scored = leaves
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

    /** Whether the node is, or contains, the current link. */
    function isActive(node: NavigationNode): boolean {
        return node.children.length
            ? navigationLeaves(node.children).some(child => child.key === activeKey.value)
            : node.key === activeKey.value;
    }

    return { activeKey, isActive };
}
