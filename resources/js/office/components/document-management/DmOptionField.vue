<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref } from 'vue';
import { plain } from '@/office/formatting/archive';

/**
 * A text field with a list of suggestions that takes any other text too.
 * Opening it shows every option; typing filters them. The arrows, Enter and
 * Escape work. With `remote` the page searches: it answers `search`, sent on
 * opening and while typing, by changing the options.
 */
export interface FieldOption {
    value: string;
    detail?: string;
    warning?: string;
}

const props = withDefaults(defineProps<{
    id: string;
    options: (string | FieldOption)[];
    maxlength?: number;
    placeholder?: string;
    remote?: boolean;
    /** Said when a remote search found nothing. */
    empty?: string;
    disabled?: boolean;
}>(), { maxlength: 200, placeholder: 'Elija o escriba', empty: '' });

const model = defineModel<string>({ default: '' });
const emit = defineEmits<{ search: [text: string]; choose: [option: FieldOption] }>();

const isOpen = ref(false);
const isFiltering = ref(false);
const active = ref(-1);
const list = ref<HTMLElement | null>(null);
let pause: ReturnType<typeof setTimeout> | undefined;

const all = computed<FieldOption[]>(() => props.options.map((option) => (typeof option === 'string' ? { value: option } : option)));
const visible = computed(() => (isFiltering.value && !props.remote ? all.value.filter(({ value }) => plain(value).includes(plain(model.value))) : all.value));
const notice = computed(() => {
    if (props.remote) {
        return visible.value.length ? '' : props.empty;
    }
    const isOther = model.value.trim() !== '' && !all.value.some(({ value }) => plain(value) === plain(model.value));

    return isOther ? `«${model.value.trim()}» no está en la lista; se guarda como lo escribió.` : '';
});

/** A short wait, so typing a word is one search. */
function ask(text: string) {
    if (props.remote) {
        clearTimeout(pause);
        pause = setTimeout(() => emit('search', text.trim()), 250);
    }
}

function reveal(element?: Element | null) {
    nextTick(() => (element ?? list.value)?.scrollIntoView({ block: 'nearest' }));
}

function open() {
    if (isOpen.value) {
        return;
    }
    isOpen.value = true;
    isFiltering.value = false;
    active.value = all.value.findIndex(({ value }) => value === model.value);
    ask(active.value >= 0 ? '' : model.value);
    reveal();
}

function type(event: Event) {
    model.value = (event.target as HTMLInputElement).value;
    isOpen.value = true;
    isFiltering.value = true;
    active.value = -1;
    ask(model.value);
}

function choose(option: FieldOption) {
    clearTimeout(pause);
    model.value = option.value;
    emit('choose', option);
    isOpen.value = false;
}

function move(steps: number) {
    if (!isOpen.value) {
        open();
        return;
    }
    const total = visible.value.length;
    if (total) {
        active.value = active.value < 0 ? (steps > 0 ? 0 : total - 1) : (active.value + steps + total) % total;
        reveal(list.value?.children[active.value]);
    }
}

function accept(event: KeyboardEvent) {
    if (isOpen.value) {
        event.preventDefault();
        const option = visible.value[active.value];
        if (option) {
            choose(option);
        }
        isOpen.value = false;
    }
}

onBeforeUnmount(() => clearTimeout(pause));
</script>

<template>
    <div class="relative w-full">
        <input
            :id="id" type="text" role="combobox" autocomplete="off" aria-autocomplete="list" :aria-expanded="isOpen" :aria-controls="`${id}-list`"
            class="h-6 w-full rounded-control border border-line bg-surface pr-6 pl-2 text-copy placeholder:text-muted focus:border-primary focus:outline-none disabled:bg-sunken disabled:text-muted"
            :aria-activedescendant="isOpen && active >= 0 ? `${id}-${active}` : undefined" :value="model" :maxlength="maxlength" :placeholder="placeholder" :disabled="disabled"
            @input="type" @focus="open" @click="open" @blur="isOpen = false" @keydown.down.prevent="move(1)" @keydown.up.prevent="move(-1)" @keydown.enter="accept" @keydown.esc="isOpen = false"
        >
        <svg class="pointer-events-none absolute top-1/2 right-1 size-4 -translate-y-1/2 fill-current text-muted" viewBox="0 0 24 24" aria-hidden="true"><path d="M7.41 8.59L12 13.17l4.59-4.58L18 10l-6 6-6-6 1.41-1.41z"></path></svg>
        <div v-show="isOpen && (visible.length || notice)" class="ui-popover absolute top-full right-0 left-0 z-50 mt-0.5 max-h-60 overflow-y-auto rounded-control border border-line bg-surface shadow-card" @mousedown.prevent>
            <ul :id="`${id}-list`" ref="list" role="listbox" class="m-0 list-none p-0">
                <li
                    v-for="(option, index) in visible" :id="`${id}-${index}`" :key="`${option.value}-${index}`" role="option" :aria-selected="option.value === model"
                    class="cursor-pointer px-2 py-0.5 text-copy" :class="index === active ? 'bg-primary-soft' : ''" @mouseenter="active = index" @click="choose(option)"
                >
                    {{ option.value }}<span v-if="option.warning" class="ml-2 text-note text-warning-text">{{ option.warning }}</span><span v-if="option.detail" class="ml-2 text-note text-muted">{{ option.detail }}</span>
                </li>
            </ul>
            <p v-if="notice" class="m-0 px-2 py-1 text-note text-muted">{{ notice }}</p>
        </div>
    </div>
</template>
