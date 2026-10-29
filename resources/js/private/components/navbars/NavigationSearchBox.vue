<script setup lang="ts">
import { computed, inject, onMounted, ref, watch } from 'vue';
import { router, usePage } from '@inertiajs/vue3';
import { useIsEmbedded } from '@/private/composables/useIsEmbedded';
import type { NavigationIndexEntry } from '@/private/types/Navigation';
import type { PrivatePageProps } from '@/private/types/PrivatePageProps';
import type { Actions } from '@/shared/actions_plugin';

/**
 * Shortcut search over every link the user can reach, like Financiero's
 * "Digite atajo". Matching ignores case and accents. Inside a Financiero
 * embed, links of another module open in a new tab instead of replacing the
 * embedded page.
 */
const props = withDefaults(defineProps<{ autofocus?: boolean, limit?: number }>(), { limit: 8 });
const emit = defineEmits<{ navigated: [] }>();

const page = usePage<PrivatePageProps>();
const isEmbedded = useIsEmbedded();
const $actions = inject<Actions>('$actions');

const query = ref('');
const selected = ref(0);
const input = ref<HTMLInputElement | null>(null);

function normalize(value: string): string {
    return value.normalize('NFD').replace(/[̀-ͯ]/g, '').toLowerCase();
}

const results = computed<NavigationIndexEntry[]>(() => {
    const terms = normalize(query.value).split(/\s+/).filter(Boolean);

    if (!terms.length) {
        return [];
    }

    return (page.props.navigationIndex ?? [])
        .filter(entry => {
            const haystack = normalize([entry.module, entry.group ?? '', entry.label].join(' '));

            return terms.every(term => haystack.includes(term));
        })
        .slice(0, props.limit);
});

watch(results, () => (selected.value = 0));

function go(entry: NavigationIndexEntry | undefined) {
    if (!entry) {
        return;
    }

    const currentModule = page.props.navigation?.module?.key ?? null;

    if (isEmbedded && entry.module_key !== currentModule) {
        $actions?.openUrl(new URL(entry.href, window.location.origin).toString(), '_blank');
    } else {
        router.visit(entry.href);
    }

    query.value = '';
    emit('navigated');
}

function move(step: number) {
    if (results.value.length) {
        selected.value = (selected.value + step + results.value.length) % results.value.length;
    }
}

onMounted(() => {
    if (props.autofocus) {
        input.value?.focus();
    }
});
</script>

<template>
    <div class="priv-nav-search">
        <div class="input-group">
            <span class="input-group-text"><i class="bi bi-search"></i></span>
            <input
                ref="input"
                v-model="query"
                type="search"
                class="form-control"
                placeholder="Ir a… (ej. facturas, mutaciones, roles)"
                aria-label="Buscar una opción del menú"
                autocomplete="off"
                @keydown.down.prevent="move(1)"
                @keydown.up.prevent="move(-1)"
                @keydown.enter.prevent="go(results[selected])"
            >
        </div>

        <div v-if="query.trim()" class="list-group mt-2">
            <button
                v-for="(entry, index) in results"
                :key="entry.key"
                type="button"
                class="list-group-item list-group-item-action d-flex justify-content-between align-items-center"
                :class="{ active: index === selected }"
                @mouseenter="selected = index"
                @click="go(entry)"
            >
                <span>
                    <span class="small opacity-75">{{ entry.module }}<template v-if="entry.group"> › {{ entry.group }}</template> ›</span>
                    {{ entry.label }}
                </span>
                <i v-if="isEmbedded && entry.module_key !== page.props.navigation?.module?.key" class="bi bi-box-arrow-up-right small"></i>
            </button>
            <div v-if="!results.length" class="list-group-item text-muted-priv small">Sin resultados.</div>
        </div>
    </div>
</template>
