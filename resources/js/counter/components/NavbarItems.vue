<script setup lang="ts">
import { Link, usePage } from '@inertiajs/vue3';
import type { RouteDefinition } from '@/wayfinder';

type Href = string | RouteDefinition<'get'>;

type Item = {
    href: Href;
    label: string;
    icon: string;
    children?: Item[];
};

defineProps<{ items: Item[]; stacked?: boolean }>();

const page = usePage();

const pathOf = (href: Href): string =>
    new URL(typeof href === 'string' ? href : href.url, 'http://placeholder.invalid').pathname;

const isActive = (item: Item): boolean => pathOf(item.href) === new URL(page.url, 'http://placeholder.invalid').pathname;

const isGroupActive = (item: Item): boolean => {
    return isActive(item) || (item.children ?? []).some(isActive);
};
</script>

<template>
    <ul
        class="nav gap-1 mb-0 navbar-items"
        :class="[stacked ? 'flex-column align-items-stretch navbar-items--stacked' : 'align-items-center']"
    >
        <li
            v-for="item in items"
            :key="item.label"
            class="nav-item"
            :class="{ 'navbar-items__group': item.children?.length }"
        >
            <Link
                :href="item.href"
                class="nav-link-pub"
                :class="{ active: item.children?.length ? isGroupActive(item) : isActive(item), 'navbar-items__toggle': item.children?.length }"
            >
                <i v-if="item.icon" :class="`bi bi-${item.icon}`"></i>
                <span>{{ item.label }}</span>
                <i v-if="item.children?.length" class="bi bi-chevron-down navbar-items__caret"></i>
            </Link>

            <template v-if="item.children?.length">
                <ul v-if="stacked" class="navbar-items__submenu-stacked">
                    <li v-for="child in item.children" :key="child.label">
                        <Link
                            :href="child.href"
                            class="nav-link-pub nav-link-pub--child"
                            :class="{ active: isActive(child) }"
                        >
                            <i v-if="child.icon" :class="`bi bi-${child.icon}`"></i>
                            <span>{{ child.label }}</span>
                        </Link>
                    </li>
                </ul>
                <ul v-else class="navbar-items__submenu shadow-sm">
                    <li v-for="child in item.children" :key="child.label">
                        <Link
                            :href="child.href"
                            class="navbar-items__submenu-item"
                            :class="{ active: isActive(child) }"
                        >
                            <i v-if="child.icon" :class="`bi bi-${child.icon}`"></i>
                            <span>{{ child.label }}</span>
                        </Link>
                    </li>
                </ul>
            </template>
        </li>
    </ul>
</template>
