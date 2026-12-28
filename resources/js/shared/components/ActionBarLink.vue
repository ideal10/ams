<script setup lang="ts">
import { UiButton } from '@ideal10/stylebook';
import { stylebookIcon } from '@/shared/stylebookIcon';

/**
 * A link of the page action bar, the same as `ActionBarButton`. Inertia
 * visits by default; `external` renders a plain anchor for file downloads and
 * other responses Inertia must not handle.
 */
withDefaults(defineProps<{
    label: string;
    href: string | { url: string };
    /** A stylebook icon name (`download`, `pdf`...); Bootstrap Icons names (`bi-download`) are translated. */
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
    <UiButton
        :href="resolveUrl(href)"
        :as="external ? 'a' : ''"
        :label="label"
        :icon-end="stylebookIcon(icon)"
    ></UiButton>
</template>
