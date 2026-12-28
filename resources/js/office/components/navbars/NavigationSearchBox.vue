<script setup lang="ts">
import { computed, inject, onBeforeUnmount, onMounted, useTemplateRef } from 'vue';
import { usePage } from '@inertiajs/vue3';
import { UiMenuSearch } from '@ideal10/stylebook';
import { useIsEmbedded } from '@/office/composables/useIsEmbedded';
import type { OfficePageProps } from '@/office/types/OfficePageProps';
import type { Actions } from '@/shared/actions_plugin';

/**
 * Shortcut search over every link the user can reach, like Financiero's
 * "Digite atajo". Matching ignores case and accents. Inside a Financiero
 * embed, links of another module open in a new tab instead of replacing the
 * embedded page.
 */
const props = withDefaults(defineProps<{ autofocus?: boolean, limit?: number }>(), { limit: 8 });
const emit = defineEmits<{ navigated: [] }>();

const page = usePage<OfficePageProps>();
const isEmbedded = useIsEmbedded();
const $actions = inject<Actions>('$actions');
const root = useTemplateRef<HTMLElement>('root');

type SearchItem = { label: string; module: string; href: string; target?: string };

const items = computed<SearchItem[]>(() => {
    const currentModule = page.props.navigation?.module?.key ?? null;

    return (page.props.navigationIndex ?? []).map(entry => ({
        label: entry.label,
        module: [entry.module, entry.group].filter(Boolean).join(' › '),
        href: entry.href,
        // A plain link (never Inertia's), so the click can be taken over below.
        target: isEmbedded && entry.module_key !== currentModule ? '_blank' : undefined,
    }));
});

function onSelect(item: SearchItem, event?: Event): void {
    if (item.target === '_blank') {
        event?.preventDefault();
        $actions?.openUrl(new URL(item.href, window.location.origin).toString(), '_blank');
    }

    emit('navigated');
}

onMounted(() => {
    if (props.autofocus) {
        root.value?.querySelector('input')?.focus();
    }
});

/*
 * UiMenuSearch reads its own root on focusout, which fires after it is gone
 * when the dialog closes with the input focused. Blurring first keeps it
 * mounted for that event.
 */
onBeforeUnmount(() => {
    root.value?.querySelector('input')?.blur();
});
</script>

<template>
    <div ref="root" class="min-h-64">
        <UiMenuSearch
            class="w-full!"
            :items="items"
            :limit="limit"
            placeholder="Ir a… (ej. facturas, mutaciones, roles)"
            @select="onSelect"
        ></UiMenuSearch>
    </div>
</template>
