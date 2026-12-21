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

const isGroupActive = (item: Item): boolean => isActive(item) || (item.children ?? []).some(isActive);

const linkClass = (active: boolean): string => active
    ? 'tw:bg-emerald-50 tw:text-emerald-800'
    : 'tw:text-slate-600 tw:hover:bg-slate-50 tw:hover:text-slate-900';
</script>

<template>
    <ul class="tw:flex tw:gap-1" :class="stacked ? 'tw:flex-col' : 'tw:items-center'">
        <li v-for="item in items" :key="item.label" class="tw:group tw:relative">
            <Link
                :href="item.href"
                class="tw:flex tw:items-center tw:gap-2 tw:rounded-lg tw:px-3 tw:py-2 tw:text-sm tw:font-medium tw:transition-colors"
                :class="linkClass(item.children?.length ? isGroupActive(item) : isActive(item))"
            >
                <i v-if="item.icon" :class="`bi bi-${item.icon}`"></i>
                <span>{{ item.label }}</span>
                <i v-if="item.children?.length && !stacked" class="bi bi-chevron-down tw:text-xs tw:opacity-60"></i>
            </Link>

            <template v-if="item.children?.length">
                <ul v-if="stacked" class="tw:mt-1 tw:ml-4 tw:flex tw:flex-col tw:gap-1 tw:border-l tw:border-slate-200 tw:pl-2">
                    <li v-for="child in item.children" :key="child.label">
                        <Link
                            :href="child.href"
                            class="tw:flex tw:items-center tw:gap-2 tw:rounded-lg tw:px-3 tw:py-2 tw:text-sm tw:font-medium tw:transition-colors"
                            :class="linkClass(isActive(child))"
                        >
                            <i v-if="child.icon" :class="`bi bi-${child.icon}`"></i>
                            <span>{{ child.label }}</span>
                        </Link>
                    </li>
                </ul>
                <!-- Opens on hover and on keyboard focus inside the group. -->
                <ul
                    v-else
                    class="tw:invisible tw:absolute tw:top-full tw:left-0 tw:z-50 tw:min-w-60 tw:rounded-xl tw:border tw:border-slate-200 tw:bg-white tw:p-1.5 tw:opacity-0 tw:shadow-lg tw:transition tw:group-hover:visible tw:group-hover:opacity-100 tw:group-focus-within:visible tw:group-focus-within:opacity-100"
                >
                    <li v-for="child in item.children" :key="child.label">
                        <Link
                            :href="child.href"
                            class="tw:flex tw:items-center tw:gap-2 tw:rounded-lg tw:px-3 tw:py-2 tw:text-sm tw:font-medium tw:transition-colors"
                            :class="linkClass(isActive(child))"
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
