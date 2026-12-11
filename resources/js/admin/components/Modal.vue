<script setup lang="ts">
/**
 * Breeze's modal: backdrop, Escape and outside click close it, Tab stays
 * inside, and the page doesn't scroll behind it.
 */
import { computed, onBeforeUnmount, ref, watch } from 'vue';

const props = withDefaults(defineProps<{ show?: boolean; maxWidth?: 'sm' | 'md' | 'lg' | 'xl' | '2xl' | '5xl'; focusable?: boolean }>(), {
    show: false,
    maxWidth: '2xl',
    focusable: false,
});
const emit = defineEmits<{ close: [] }>();

const root = ref<HTMLElement | null>(null);
const maxWidthClass = computed(() => ({
    sm: 'sm:max-w-sm', md: 'sm:max-w-md', lg: 'sm:max-w-lg', xl: 'sm:max-w-xl', '2xl': 'sm:max-w-2xl', '5xl': 'sm:max-w-5xl',
}[props.maxWidth]));

const focusables = (): HTMLElement[] => [...(root.value?.querySelectorAll<HTMLElement>('a, button, input:not([type=\'hidden\']), textarea, select, details, [tabindex]:not([tabindex=\'-1\'])') ?? [])]
    .filter((el) => !el.hasAttribute('disabled'));

function onKeydown(e: KeyboardEvent): void {
    if (e.key === 'Escape') {
        emit('close');
    } else if (e.key === 'Tab') {
        const list = focusables();

        if (!list.length) {
            return;
        }

        e.preventDefault();
        const i = list.indexOf(document.activeElement as HTMLElement);
        const next = e.shiftKey ? (i <= 0 ? list.length - 1 : i - 1) : (i + 1) % list.length;
        list[next]?.focus();
    }
}

watch(() => props.show, (open) => {
    document.body.classList.toggle('overflow-y-hidden', open);

    if (open) {
        document.addEventListener('keydown', onKeydown);

        if (props.focusable) {
            setTimeout(() => focusables()[0]?.focus(), 100);
        }
    } else {
        document.removeEventListener('keydown', onKeydown);
    }
}, { immediate: true });
onBeforeUnmount(() => {
    document.body.classList.remove('overflow-y-hidden');
    document.removeEventListener('keydown', onKeydown);
});
</script>

<template>
    <!-- Kept on screen while the panel's leave transition runs. -->
    <Transition leave-active-class="duration-200">
    <div v-show="show" ref="root" class="fixed inset-0 overflow-y-auto px-4 py-6 sm:px-0 z-50">
        <Transition
            enter-active-class="ease-out duration-300" enter-from-class="opacity-0" enter-to-class="opacity-100"
            leave-active-class="ease-in duration-200" leave-from-class="opacity-100" leave-to-class="opacity-0"
        >
            <div v-show="show" class="fixed inset-0 transform transition-all" @click="emit('close')">
                <div class="absolute inset-0 bg-gray-500 opacity-75"></div>
            </div>
        </Transition>

        <Transition
            enter-active-class="ease-out duration-300" enter-from-class="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95" enter-to-class="opacity-100 translate-y-0 sm:scale-100"
            leave-active-class="ease-in duration-200" leave-from-class="opacity-100 translate-y-0 sm:scale-100" leave-to-class="opacity-0 translate-y-4 sm:translate-y-0 sm:scale-95"
        >
            <div v-show="show" :class="['relative mb-6 bg-white rounded-2xl overflow-hidden shadow-xl transform transition-all sm:w-full sm:mx-auto', maxWidthClass]">
                <slot />
            </div>
        </Transition>
    </div>
    </Transition>
</template>
