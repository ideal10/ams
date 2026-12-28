<script setup lang="ts">
import { UiPageTitle } from '@ideal10/stylebook';

/** The heading of a page that does not go through `UiFormPage` or `UiSearchPage`: what the screen does, an optional line above and below it, and the default slot beside it. */
defineProps<{
    title: string;
    eyebrow?: string;
    subtitle?: string;
}>();
</script>

<template>
    <div>
        <p v-if="eyebrow" class="mb-0.5 text-caption font-semibold tracking-wide text-muted uppercase">{{ eyebrow }}</p>

        <UiPageTitle :title="title" :text="subtitle">
            <template v-if="$slots.default" #actions>
                <slot></slot>
            </template>
        </UiPageTitle>
    </div>
</template>
