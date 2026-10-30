<script setup lang="ts">
import { computed, inject, ref } from 'vue';
import { Link, usePage } from '@inertiajs/vue3';
import { useActiveNavigation } from '@/private/composables/useActiveNavigation';
import { useIsEmbedded } from '@/private/composables/useIsEmbedded';
import { useNavOverflow } from '@/private/composables/useNavOverflow';
import NavigationMenuEntries from '@/private/components/navbars/NavigationMenuEntries.vue';
import type { NavigationNode } from '@/private/types/Navigation';
import type { PrivatePageProps } from '@/private/types/PrivatePageProps';
import type { Actions } from '@/shared/actions_plugin';

/**
 * The current module's navbar. Top-level items that do not fit move into a
 * trailing "Más" dropdown (all of them, as "Menú", on narrow screens), so the
 * bar never wraps or pushes the page wider however many items a module has.
 */
const page = usePage<PrivatePageProps>();
const isEmbedded = useIsEmbedded();
const $actions = inject<Actions>('$actions');

const nodes = computed<NavigationNode[]>(() => page.props.navigation?.items ?? []);
const { activeKey, isActive } = useActiveNavigation(nodes);

const container = ref<HTMLElement | null>(null);
const measurer = ref<HTMLElement | null>(null);
const { visibleCount, isNarrow } = useNavOverflow(container, measurer, nodes);

const visible = computed(() => nodes.value.slice(0, visibleCount.value));
const overflow = computed(() => nodes.value.slice(visibleCount.value));
const overflowIsActive = computed(() => overflow.value.some(isActive));

/** Lets open menus escape the bar's `overflow: hidden`. */
const popperConfig = '{"strategy":"fixed"}';

function runAction(node: NavigationNode) {
    if (node.action) {
        $actions?.topPostAction(node.action);
    }
}
</script>

<template>
    <div class="priv-navbar__nav-area">
        <ul ref="container" class="priv-navbar__nav">
            <template v-for="node in visible" :key="node.key">
                <li v-if="node.children.length" class="nav-item dropdown">
                    <button
                        type="button"
                        class="priv-nav-btn dropdown-toggle"
                        :class="{ active: isActive(node) }"
                        data-bs-toggle="dropdown"
                        :data-bs-popper-config="popperConfig"
                        aria-expanded="false"
                    >
                        {{ node.label }}
                    </button>

                    <div class="dropdown-menu p-2">
                        <NavigationMenuEntries :nodes="node.children" :active-key="activeKey"></NavigationMenuEntries>
                    </div>
                </li>

                <li v-else-if="node.href" class="nav-item">
                    <button v-if="isEmbedded && node.action" type="button" class="priv-nav-link" @click="runAction(node)">{{ node.label }}</button>
                    <Link v-else :href="node.href" class="priv-nav-link" :class="{ active: activeKey === node.key }">{{ node.label }}</Link>
                </li>
            </template>

            <li v-if="overflow.length" class="nav-item dropdown">
                <button
                    type="button"
                    class="priv-nav-btn dropdown-toggle"
                    :class="{ active: overflowIsActive }"
                    data-bs-toggle="dropdown"
                    :data-bs-popper-config="popperConfig"
                    aria-expanded="false"
                    :aria-label="isNarrow ? 'Menú' : undefined"
                    :title="isNarrow ? 'Menú' : undefined"
                >
                    <i v-if="isNarrow" class="bi bi-list"></i>
                    <template v-else>Más</template>
                </button>

                <div class="dropdown-menu dropdown-menu-end p-2 priv-nav-overflow">
                    <NavigationMenuEntries :nodes="overflow" :active-key="activeKey"></NavigationMenuEntries>
                </div>
            </li>
        </ul>

        <!-- Invisible copy of every item, measured to decide what fits. -->
        <ul ref="measurer" class="priv-navbar__nav priv-navbar__nav--measure" aria-hidden="true">
            <li v-for="node in nodes" :key="node.key" class="nav-item">
                <span :class="node.children.length ? 'priv-nav-btn' : 'priv-nav-link'">{{ node.label }}</span>
            </li>
            <li class="nav-item"><span class="priv-nav-btn">Más</span></li>
        </ul>
    </div>
</template>
