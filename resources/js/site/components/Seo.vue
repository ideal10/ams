<script setup lang="ts">
// The page's <title> and the tags used by search engines and link previews
// (WhatsApp, Facebook, LinkedIn, X…). Rendered on the server (SSR), so they
// are in the HTML crawlers receive.
import { Head, usePage } from '@inertiajs/vue3';
import { computed } from 'vue';
import type { SitePageProps } from '@/site/types/SitePageProps';

const props = withDefaults(defineProps<{
    title: string;
    description?: string;
}>(), {
    description: 'IDEAL.10: software ERP en la nube para la gestión administrativa, financiera y normativa de entidades públicas territoriales.',
});

const page = usePage<SitePageProps>();
const fullTitle = computed(() => `${props.title} - IDEAL.10`);
const url = computed(() => page.props.location);
const origin = computed(() => page.props.origin);
</script>

<template>
    <Head>
        <title>{{ fullTitle }}</title>
        <meta head-key="description" name="description" :content="description">
        <link head-key="canonical" rel="canonical" :href="url">
        <meta head-key="og:type" property="og:type" content="website">
        <meta head-key="og:site_name" property="og:site_name" content="IDEAL.10">
        <meta head-key="og:locale" property="og:locale" content="es_CO">
        <meta head-key="og:title" property="og:title" :content="fullTitle">
        <meta head-key="og:description" property="og:description" :content="description">
        <meta head-key="og:url" property="og:url" :content="url">
        <meta head-key="og:image" property="og:image" :content="`${origin}/assets/img/og-image.png`">
        <meta head-key="og:image:width" property="og:image:width" content="1200">
        <meta head-key="og:image:height" property="og:image:height" content="630">
        <meta head-key="og:image:alt" property="og:image:alt" content="IDEAL.10: ERP en la nube para entidades públicas">
        <meta head-key="twitter:card" name="twitter:card" content="summary_large_image">
    </Head>
</template>
