<script setup lang="ts">
// Breeze's dropdown: opens on the trigger, closes on an outside click,
// Escape or a click inside the menu.
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';

const props = withDefaults(defineProps<{ align?: 'left' | 'right' | 'top'; width?: string; contentClasses?: string }>(), {
    align: 'right',
    width: '48',
    contentClasses: 'py-1 bg-white',
});

const open = ref(false);
const root = ref<HTMLElement | null>(null);

const alignmentClasses = computed(() => ({
    left: 'ltr:origin-top-left rtl:origin-top-right start-0',
    top: 'origin-top',
    right: 'ltr:origin-top-right rtl:origin-top-left end-0',
}[props.align]));
const widthClass = computed(() => (props.width === '48' ? 'w-48' : props.width));

function onClick(e: MouseEvent): void {
    if (open.value && !root.value?.contains(e.target as Node)) {
        open.value = false;
    }
}
function onKey(e: KeyboardEvent): void {
    if (e.key === 'Escape') {
        open.value = false;
    }
}
onMounted(() => {
    document.addEventListener('click', onClick);
    document.addEventListener('keydown', onKey);
});
onBeforeUnmount(() => {
    document.removeEventListener('click', onClick);
    document.removeEventListener('keydown', onKey);
});
</script>

<template>
    <div ref="root" class="relative">
        <div @click="open = !open">
            <slot name="trigger" />
        </div>

        <Transition
            enter-active-class="transition ease-out duration-200"
            enter-from-class="opacity-0 scale-95"
            enter-to-class="opacity-100 scale-100"
            leave-active-class="transition ease-in duration-75"
            leave-from-class="opacity-100 scale-100"
            leave-to-class="opacity-0 scale-95"
        >
            <div v-show="open" :class="['absolute z-50 mt-2 rounded-md shadow-lg', widthClass, alignmentClasses]" style="display: none;" @click="open = false">
                <div :class="['rounded-md ring-1 ring-black ring-opacity-5', contentClasses]">
                    <slot name="content" />
                </div>
            </div>
        </Transition>
    </div>
</template>
