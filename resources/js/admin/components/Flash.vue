<script setup lang="ts">
// The panel's flash messages: the plain confirmation (`flash.status`, green)
// and AMS's error/warning/success/info. The ✕ fades one out; a new message
// shows it again.
import { usePage } from '@inertiajs/vue3';
import { computed, ref, watch } from 'vue';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import type { AdminPageProps } from '@/admin/types/AdminPageProps';

type Kind = 'status' | 'success' | 'info' | 'warning' | 'error';

const page = usePage<AdminPageProps>();
const hidden = ref<Kind[]>([]);
const fading = ref<Kind[]>([]);

const styles: Record<Kind, string> = {
    status: 'border-emerald-100 bg-emerald-50 text-emerald-700',
    success: 'border-emerald-100 bg-emerald-50 text-emerald-700',
    info: 'border-sky-100 bg-sky-50 text-sky-800',
    warning: 'border-amber-200 bg-amber-50 text-amber-800',
    error: 'border-red-200 bg-red-50 text-red-700',
};

const messages = computed(() => (['error', 'warning', 'status', 'success', 'info'] as Kind[])
    .map((kind) => ({ kind, text: page.props.flash?.[kind] }))
    .filter((message): message is { kind: Kind; text: string } => !!message.text && !hidden.value.includes(message.kind)));

watch(() => page.props.flash, () => {
    hidden.value = [];
    fading.value = [];
});

function dismiss(kind: Kind): void {
    fading.value.push(kind);
    setTimeout(() => hidden.value.push(kind), 300);
}
</script>

<template>
    <div v-if="messages.length" class="mb-4 space-y-2">
        <div v-for="message in messages" :id="message.kind === 'status' ? 'admin-flash' : `admin-flash-${message.kind}`" :key="message.kind"
             :class="['flex items-center justify-between rounded-xl border p-4 text-sm font-medium', styles[message.kind], fading.includes(message.kind) ? 'transition-opacity duration-300 ease-out opacity-0' : '']"
             role="alert">
            <span>{{ message.text }}</span>
            <button type="button" class="btn-icon" :aria-label="__('Cerrar')" @click="dismiss(message.kind)">
                <AdminIcon name="x-mark" class="h-4 w-4" />
            </button>
        </div>
    </div>
</template>
