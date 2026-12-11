<script setup lang="ts">
import { Link } from '@inertiajs/vue3';

/**
 * A link of the page action bar, styled like `ActionBarButton`. Inertia
 * visits by default; `external` renders a plain anchor for file downloads and
 * other responses Inertia must not handle.
 */
withDefaults(defineProps<{
    label: string;
    href: string | { url: string };
    /** Bootstrap Icons name, e.g. `bi-download`. */
    icon?: string;
    external?: boolean;
}>(), {
    external: false,
});

function resolveUrl(href: string | { url: string }): string {
    return typeof href === 'string' ? href : href.url;
}
</script>

<template>
    <a v-if="external" class="btn btn-action" :href="resolveUrl(href)">
        <span>{{ label }}</span>
        <i v-if="icon" :class="['bi', icon]" aria-hidden="true"></i>
    </a>
    <Link v-else class="btn btn-action" :href="resolveUrl(href)">
        <span>{{ label }}</span>
        <i v-if="icon" :class="['bi', icon]" aria-hidden="true"></i>
    </Link>
</template>
