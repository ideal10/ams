<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, useId, watch } from 'vue';

interface PickerActivity {
    id: number;
    code: string;
    name: string;
}

const props = defineProps<{
    activities: PickerActivity[];
    label: string;
    invalid?: boolean;
}>();

const model = defineModel<number | null>();

const MAX_SHOWN = 100;

const root = ref<HTMLElement | null>(null);
const search = ref<HTMLInputElement | null>(null);
const open = ref(false);
const query = ref('');
const highlighted = ref(0);
const listId = useId();

const selected = computed(() => props.activities.find((activity) => activity.id === model.value) ?? null);

/** Lower case without accents, so "tecnico" finds "TÉCNICO". */
function normalize(text: string): string {
    return text.normalize('NFD').replace(/\p{M}/gu, '').toLowerCase();
}

const matches = computed(() => {
    const terms = normalize(query.value).split(/\s+/).filter(Boolean);
    const found = props.activities.filter((activity) => {
        const haystack = normalize(`${activity.code} ${activity.name}`);

        return terms.every((term) => haystack.includes(term));
    });

    return found.slice(0, MAX_SHOWN);
});

watch(matches, () => {
    highlighted.value = 0;
});

async function openPanel(): Promise<void> {
    open.value = true;
    query.value = '';
    await nextTick();
    search.value?.focus();
}

function close(): void {
    open.value = false;
}

function choose(activity: PickerActivity): void {
    model.value = activity.id;
    close();
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        event.preventDefault();
        close();
    } else if (event.key === 'ArrowDown') {
        event.preventDefault();
        highlighted.value = Math.min(highlighted.value + 1, matches.value.length - 1);
    } else if (event.key === 'ArrowUp') {
        event.preventDefault();
        highlighted.value = Math.max(highlighted.value - 1, 0);
    } else if (event.key === 'Enter') {
        event.preventDefault();
        const activity = matches.value[highlighted.value];

        if (activity) {
            choose(activity);
        }
    }
}

function onOutsideClick(event: MouseEvent): void {
    if (open.value && root.value && !root.value.contains(event.target as Node)) {
        close();
    }
}

onMounted(() => document.addEventListener('mousedown', onOutsideClick));
onBeforeUnmount(() => document.removeEventListener('mousedown', onOutsideClick));
</script>

<template>
    <div ref="root" class="ica-picker" @keydown.esc="close">
        <button
            type="button"
            class="ica-field ica-field--left ica-picker__field"
            :class="{ 'ica-field--invalid': invalid }"
            aria-haspopup="listbox"
            :aria-expanded="open"
            :aria-controls="open ? listId : undefined"
            :aria-label="label"
            :title="selected ? `${selected.code} — ${selected.name}` : 'Seleccione una actividad'"
            @click="open ? close() : openPanel()"
        >
            <span class="ica-picker__text" :class="{ 'ica-picker__text--placeholder': !selected }">{{ selected ? `${selected.code} — ${selected.name}` : 'Seleccione una actividad' }}</span>
            <i class="bi bi-search ica-picker__icon" aria-hidden="true"></i>
        </button>

        <div v-if="open" class="ica-picker__panel">
            <input
                ref="search"
                v-model="query"
                type="search"
                class="ica-field ica-field--left ica-picker__search"
                placeholder="Buscar por código o nombre"
                aria-label="Buscar actividad"
                role="combobox"
                aria-expanded="true"
                :aria-controls="listId"
                :aria-activedescendant="matches[highlighted] ? `${listId}-${matches[highlighted].id}` : undefined"
                autocomplete="off"
                @keydown="onKeydown"
            >
            <ul :id="listId" class="ica-picker__list" role="listbox" :aria-label="label">
                <li v-for="(activity, position) in matches" :key="activity.id" role="presentation">
                    <button
                        :id="`${listId}-${activity.id}`"
                        type="button"
                        role="option"
                        class="ica-picker__option"
                        :aria-selected="position === highlighted"
                        @click="choose(activity)"
                        @mousemove="highlighted = position"
                    >
                        <strong>{{ activity.code }}</strong> — {{ activity.name }}
                    </button>
                </li>
            </ul>
            <p v-if="!matches.length" class="ica-picker__empty">No hay actividades con ese texto.</p>
        </div>
    </div>
</template>
