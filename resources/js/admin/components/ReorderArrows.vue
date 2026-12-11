<script setup lang="ts">
/**
 * Position of a row in a hand-ordered Admin list, with ↑↓ buttons. Each
 * button posts every id in the order it would leave the list (this row
 * swapped with its neighbour) to `action`.
 */
import { router } from '@inertiajs/vue3';
import { computed } from 'vue';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import { useTrans } from '@/admin/lib/i18n';

const props = defineProps<{ action: string; ids: (number | string)[]; index: number }>();

const __ = useTrans();
const moves = computed(() => [
    { to: props.index - 1, icon: 'arrow-up', label: __('Subir') },
    { to: props.index + 1, icon: 'arrow-down', label: __('Bajar') },
].map((move) => ({ ...move, possible: move.to >= 0 && move.to < props.ids.length })));

function move(to: number): void {
    const order = [...props.ids];
    [order[props.index], order[to]] = [order[to]!, order[props.index]!];
    router.post(props.action, { ids: order }, { preserveScroll: true });
}
</script>

<template>
    <div class="flex items-center gap-1">
        <span class="w-6 text-right tabular-nums">{{ index + 1 }}</span>
        <form v-for="m in moves" :key="m.icon" :action="action" method="POST" @submit.prevent="move(m.to)">
            <button type="submit" class="btn-icon disabled:pointer-events-none disabled:opacity-30" :title="m.label" :disabled="!m.possible">
                <AdminIcon :name="m.icon" class="h-4 w-4" />
                <span class="sr-only">{{ m.label }}</span>
            </button>
        </form>
    </div>
</template>
