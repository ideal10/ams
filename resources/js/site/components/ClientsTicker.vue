<script setup lang="ts">
/**
 * Infinite-scrolling clients ticker.
 *
 * The list is rendered twice (the copy hidden from screen readers) so there
 * is always content past the wrap point. Once mounted, the offset of the
 * first copied item is measured and set as `--clients-shift`: the CSS
 * animation `clients-scroll` (ideal10/components.css) translates by exactly that distance,
 * so the loop is seamless. `data-animated` starts it, and the CSS pauses it
 * on hover.
 */
import { nextTick, onMounted, ref } from 'vue';
import type { SiteClient } from '@/site/types/SitePageProps';

const props = defineProps<{ clients: SiteClient[] }>();

const track = ref<HTMLUListElement | null>(null);
const copied = ref(false);

onMounted(async () => {
    if (props.clients.length === 0) return;

    copied.value = true;
    await nextTick();

    const list = track.value;
    const firstCopy = list?.children[props.clients.length];
    if (!list || !firstCopy) return;

    const shift = Math.round(firstCopy.getBoundingClientRect().left - list.getBoundingClientRect().left);
    if (shift <= 0) return;

    list.style.setProperty('--clients-shift', `${shift}px`);
    list.dataset.animated = 'true';
});
</script>

<template>
    <div class="clients-ticker" data-clients-ticker>
        <ul ref="track" class="clients-track" data-clients-ticker-track>
            <li v-for="client in clients" :key="client.id" class="flex w-32 shrink-0 flex-col items-center gap-2 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                <img class="h-12 w-12 object-contain" :src="client.img ?? undefined" width="48" height="48" :alt="client.name">
                <span class="text-center text-[0.6rem] font-bold uppercase leading-tight tracking-wide text-slate-500 dark:text-slate-400">{{ client.name }}</span>
            </li>
            <template v-if="copied">
                <li v-for="client in clients" :key="`copy-${client.id}`" aria-hidden="true" class="flex w-32 shrink-0 flex-col items-center gap-2 rounded-xl border border-slate-200 bg-white p-4 shadow-sm dark:border-slate-700 dark:bg-slate-900">
                    <img class="h-12 w-12 object-contain" :src="client.img ?? undefined" width="48" height="48" :alt="client.name">
                    <span class="text-center text-[0.6rem] font-bold uppercase leading-tight tracking-wide text-slate-500 dark:text-slate-400">{{ client.name }}</span>
                </li>
            </template>
        </ul>
    </div>
</template>
