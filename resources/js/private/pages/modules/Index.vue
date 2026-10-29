<script setup lang="ts">
import { computed } from 'vue';
import { Link } from '@inertiajs/vue3';
import Layout from '@/private/layouts/Default.vue';
import InfoCard from '@/private/components/layout/InfoCard.vue';
import PendingWorkList from '@/private/components/dashboard/PendingWorkList.vue';
import type { NavigationModuleSummary, NavigationNode, PendingWorkCounter } from '@/private/types/Navigation';

/**
 * Landing page of a module: its navbar laid out as cards. Top-level links
 * share an "Accesos" card; each group gets its own.
 */
const props = defineProps<{
    module: Omit<NavigationModuleSummary, 'href'>,
    sections: NavigationNode[],
    pendingWork?: PendingWorkCounter[],
}>();

const directLinks = computed(() => props.sections.filter(node => !node.children.length && node.href && node.key !== 'home'));
const groups = computed(() => props.sections.filter(node => node.children.length));
</script>

<template>
    <Layout :title="module.label">
        <p class="text-muted-priv mb-3">{{ module.description }}</p>

        <div class="row g-3">
            <div class="col-12 col-lg-4">
                <PendingWorkList :counters="pendingWork"></PendingWorkList>
            </div>

            <div v-if="directLinks.length" class="col-12 col-md-6 col-lg-4">
                <InfoCard title="Accesos" :icon="module.icon">
                    <div class="list-group list-group-flush mt-2">
                        <Link v-for="link in directLinks" :key="link.key" :href="link.href!" class="list-group-item list-group-item-action px-1">
                            {{ link.label }}
                        </Link>
                    </div>
                </InfoCard>
            </div>

            <div v-for="group in groups" :key="group.key" class="col-12 col-md-6 col-lg-4">
                <InfoCard :title="group.label ?? ''">
                    <div class="list-group list-group-flush mt-2">
                        <template v-for="(child, index) in group.children" :key="`${child.key}-${index}`">
                            <div v-if="child.divider" class="pt-3" aria-hidden="true"></div>
                            <Link v-else-if="child.href" :href="child.href" class="list-group-item list-group-item-action px-1">
                                {{ child.label }}
                            </Link>
                        </template>
                    </div>
                </InfoCard>
            </div>
        </div>
    </Layout>
</template>
