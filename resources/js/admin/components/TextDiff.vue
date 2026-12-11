<script setup lang="ts">
/**
 * What changed in a long text (a page's content, the data policy), for the
 * audit log: removed lines in red, added ones in green, with one unchanged
 * line around each change and the rest folded. "Ver texto completo" shows
 * both whole texts. With only one side (created, deleted, the first version
 * of something) it shows that text.
 *
 * Lines are compared whole (blank lines ignored), with a longest common
 * subsequence: fine for texts of a few hundred lines.
 */
import { computed, ref } from 'vue';

type Op = { type: 'same' | 'add' | 'del'; text: string };
type Row = Op | { type: 'fold'; count: number };

const props = withDefaults(defineProps<{
    before?: string | null;
    after?: string | null;
    // Entries from before long texts were kept whole only have their start.
    truncated?: boolean;
}>(), { before: null, after: null, truncated: false });

const CONTEXT = 1;
const full = ref(false);
const lines = (text: string | null): string[] => (text ?? '').split('\n').filter((line) => line.trim() !== '');

const single = computed(() => props.before === null || props.after === null);

const ops = computed<Op[]>(() => {
    if (single.value) {
        return [];
    }

    const a = lines(props.before);
    const b = lines(props.after);

    // lcs[i][j]: longest common run of a[i..] and b[j..].
    const lcs = Array.from({ length: a.length + 1 }, () => new Uint16Array(b.length + 1));
    for (let i = a.length - 1; i >= 0; i--) {
        for (let j = b.length - 1; j >= 0; j--) {
            lcs[i]![j] = a[i] === b[j] ? lcs[i + 1]![j + 1]! + 1 : Math.max(lcs[i + 1]![j]!, lcs[i]![j + 1]!);
        }
    }

    const result: Op[] = [];
    let i = 0;
    let j = 0;
    while (i < a.length || j < b.length) {
        if (i < a.length && j < b.length && a[i] === b[j]) {
            result.push({ type: 'same', text: a[i]! });
            i++;
            j++;
        } else if (i < a.length && (j === b.length || lcs[i + 1]![j]! >= lcs[i]![j + 1]!)) {
            // Removed lines first, then what replaced them.
            result.push({ type: 'del', text: a[i++]! });
        } else {
            result.push({ type: 'add', text: b[j++]! });
        }
    }

    return result;
});

const hasChanges = computed(() => ops.value.some((op) => op.type !== 'same'));

// Changed lines with their context; runs of unchanged lines become one "fold".
const rows = computed<Row[]>(() => {
    const keep = ops.value.map((op, index) => op.type !== 'same'
        || ops.value.slice(Math.max(0, index - CONTEXT), index + CONTEXT + 1).some((near) => near.type !== 'same'));

    const result: Row[] = [];
    ops.value.forEach((op, index) => {
        const last = result.at(-1);

        if (keep[index]) {
            result.push(op);
        } else if (last?.type === 'fold') {
            last.count++;
        } else {
            result.push({ type: 'fold', count: 1 });
        }
    });

    return result;
});

const styles: Record<Op['type'], string> = {
    same: 'text-slate-600',
    add: 'bg-emerald-50 text-emerald-900 before:content-["+"] before:text-emerald-500',
    del: 'bg-red-50 text-red-800 line-through decoration-red-300 before:content-["−"] before:text-red-400',
};
</script>

<template>
    <div class="space-y-2">
        <p v-if="truncated" class="rounded-lg bg-amber-50 px-3 py-2 text-xs text-amber-800">
            {{ __('Registro anterior a que se guardara el texto completo: solo se ve su inicio.') }}
        </p>

        <div v-if="single" class="max-h-80 overflow-y-auto whitespace-pre-wrap break-words rounded-lg bg-white p-3 text-xs leading-5 text-slate-700 ring-1 ring-slate-200">{{ after ?? before }}</div>

        <template v-else>
            <p v-if="!hasChanges" class="text-xs text-slate-500">{{ __('El texto no cambió (solo espacios o saltos de línea).') }}</p>
            <ol v-else class="overflow-hidden rounded-lg bg-white text-xs leading-5 ring-1 ring-slate-200">
                <li v-for="(row, index) in rows" :key="index"
                    :class="row.type === 'fold'
                        ? 'bg-slate-50 px-3 py-1 text-center text-[11px] text-slate-400'
                        : ['whitespace-pre-wrap break-words border-t border-slate-100 px-3 py-1.5 first:border-t-0 before:mr-2 before:inline-block before:w-2 before:font-bold', styles[row.type]]">
                    <template v-if="row.type === 'fold'">{{ row.count === 1 ? __('1 línea sin cambios') : __(':count líneas sin cambios', { count: row.count }) }}</template>
                    <template v-else>{{ row.text }}</template>
                </li>
            </ol>

            <button type="button" class="text-xs font-semibold text-emerald-700 hover:underline" :aria-expanded="full ? 'true' : 'false'" @click="full = !full">
                {{ full ? __('Ocultar texto completo') : __('Ver texto completo') }}
            </button>
            <div v-if="full" class="grid gap-3 lg:grid-cols-2">
                <div>
                    <p class="mb-1 text-xs font-semibold text-slate-500">{{ __('Antes') }}</p>
                    <div class="max-h-96 overflow-y-auto whitespace-pre-wrap break-words rounded-lg bg-white p-3 text-xs leading-5 text-slate-700 ring-1 ring-slate-200">{{ before }}</div>
                </div>
                <div>
                    <p class="mb-1 text-xs font-semibold text-slate-500">{{ __('Después') }}</p>
                    <div class="max-h-96 overflow-y-auto whitespace-pre-wrap break-words rounded-lg bg-white p-3 text-xs leading-5 text-slate-700 ring-1 ring-slate-200">{{ after }}</div>
                </div>
            </div>
        </template>
    </div>
</template>
