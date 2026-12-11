<script setup lang="ts">
/**
 * The Admin's shared delete confirmation. A row's delete button calls
 * open(url, warning): `warning` is a consequence specific to that row (e.g.
 * entities that lose a client's logo). Escape and a click outside close it.
 */
import { router } from '@inertiajs/vue3';
import { onBeforeUnmount, ref, watch } from 'vue';
import AdminIcon from '@/admin/components/AdminIcon.vue';

defineProps<{ title?: string; text?: string }>();

const show = ref(false);
const action = ref('');
const warning = ref('');
const processing = ref(false);

function open(url: string, rowWarning: string | null = null): void {
    action.value = url;
    warning.value = rowWarning ?? '';
    show.value = true;
}
function close(): void {
    show.value = false;
}
function submit(): void {
    router.delete(action.value, {
        preserveScroll: true,
        onStart: () => (processing.value = true),
        onFinish: () => {
            processing.value = false;
            close();
        },
    });
}
function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        close();
    }
}

watch(show, (isOpen) => {
    document.body.classList.toggle('overflow-hidden', isOpen);

    if (isOpen) {
        document.addEventListener('keydown', onKeydown);
    } else {
        document.removeEventListener('keydown', onKeydown);
    }
});
onBeforeUnmount(() => {
    document.body.classList.remove('overflow-hidden');
    document.removeEventListener('keydown', onKeydown);
});

defineExpose({ open, close });
</script>

<template>
    <div id="delete-modal" tabindex="-1" :aria-hidden="show ? undefined : 'true'" :aria-modal="show ? 'true' : undefined" :role="show ? 'dialog' : undefined"
         :class="['fixed inset-0 z-50 h-modal w-full items-center justify-center overflow-y-auto overflow-x-hidden p-4 md:h-full', show ? 'flex' : 'hidden']"
         @click.self="close">
        <div class="relative h-full w-full max-w-md md:h-auto">
            <div class="relative rounded-2xl bg-white p-6 text-center shadow-xl">
                <button type="button" class="btn-icon absolute right-2.5 top-2.5" @click="close">
                    <AdminIcon name="x-mark" class="h-4 w-4" />
                    <span class="sr-only">{{ __('Cerrar') }}</span>
                </button>

                <div class="icon-tile mx-auto mb-4 h-12 w-12 bg-red-100 text-red-600">
                    <AdminIcon name="trash" class="h-6 w-6" />
                </div>

                <h3 class="mb-1 text-lg font-semibold text-slate-900">{{ title ?? __('¿Eliminar este elemento?') }}</h3>
                <p class="mb-5 text-sm text-slate-500">{{ text ?? __('Esta acción no se puede deshacer.') }}</p>

                <p v-if="warning" id="delete-modal-warning" class="mb-5 rounded-xl border border-amber-200 bg-amber-50 p-3 text-left text-sm text-amber-800" role="alert">{{ warning }}</p>

                <div class="flex justify-center gap-3">
                    <button type="button" class="btn-secondary !px-4 !py-2 text-sm" @click="close">{{ __('Cancelar') }}</button>

                    <form id="delete-form" method="POST" :action="action" @submit.prevent="submit">
                        <button type="submit" class="btn-danger !px-4 !py-2 text-sm" :disabled="processing">{{ __('Eliminar') }}</button>
                    </form>
                </div>
            </div>
        </div>
    </div>
</template>
