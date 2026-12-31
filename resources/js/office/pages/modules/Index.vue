<script setup lang="ts">
import { computed } from 'vue';
import { UiList } from '@ideal10/stylebook';
import Layout from '@/office/layouts/Default.vue';
import InfoCard from '@/office/components/layout/InfoCard.vue';
import PendingWorkList from '@/office/components/dashboard/PendingWorkList.vue';
import type { NavigationModuleSummary, NavigationNode, PendingWorkCounter } from '@/office/types/Navigation';

/**
 * Landing page of a module: its navbar laid out as cards. Top-level links
 * share an "Accesos" card; each group gets its own, with a heading for each
 * group inside it.
 */
const props = defineProps<{
    module: Omit<NavigationModuleSummary, 'href'>,
    sections: NavigationNode[],
    pendingWork?: PendingWorkCounter[],
}>();

const directLinks = computed(() => props.sections.filter(node => !node.children.length && node.href && node.key !== 'home'));
const groups = computed(() => props.sections.filter(node => node.children.length));

type Section = { title: string | null, links: { label: string, href: string }[] };

/** The links of a group, split wherever the navbar has a divider or a group inside. */
function sectionsOf(group: NavigationNode, title: string | null = null): Section[] {
    const sections: Section[] = [{ title, links: [] }];

    group.children.forEach(child => {
        if (child.children.length) {
            sections.push(...sectionsOf(child, child.label), { title: null, links: [] });
        } else if (child.divider) {
            sections.push({ title: null, links: [] });
        } else if (child.href) {
            sections[sections.length - 1].links.push({ label: child.label ?? '', href: child.href });
        }
    });

    return sections.filter(section => section.links.length);
}
</script>

<template>
    <Layout :title="module.label">
        <p class="m-0 text-muted">{{ module.description }}</p>

        <div class="grid grid-cols-1 gap-gap md:grid-cols-2 lg:grid-cols-3">
            <PendingWorkList :counters="pendingWork"></PendingWorkList>

            <InfoCard v-if="directLinks.length" title="Accesos" :icon="module.icon">
                <UiList :items="directLinks.map(link => ({ label: link.label ?? '', href: link.href! }))"></UiList>
            </InfoCard>

            <InfoCard v-for="group in groups" :key="group.key" :title="group.label ?? ''">
                <template v-for="(section, index) in sectionsOf(group)" :key="index">
                    <h3 v-if="section.title" class="m-0 text-note font-semibold text-muted">{{ section.title }}</h3>
                    <UiList :items="section.links"></UiList>
                    <div v-if="index < sectionsOf(group).length - 1" class="pt-3" aria-hidden="true"></div>
                </template>
            </InfoCard>
        </div>
    </Layout>
</template>
