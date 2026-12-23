<script setup lang="ts">
import { ref } from 'vue';
import DmPersonDialog from '@/office/components/document-management/DmPersonDialog.vue';
import { employees } from '@/routes/office/mipg/processes';
import type { Person } from '@/office/types/documentManagement';

/** An employee of the entity, picked in a window. The name is only to show it: the server reads it again. */
defineProps<{ label: string; empty?: string; required?: boolean; /** Where the employees are read from, for who does not see the processes. */ url?: string }>();

const document = defineModel<string>({ required: true });
const name = defineModel<string>('name', { default: '' });
const isOpen = ref(false);

function choose(person: Person | null) {
    document.value = person?.identification_number ?? '';
    name.value = person?.name ?? '';
    isOpen.value = false;
}
</script>

<template>
    <div class="flex flex-col gap-0.5">
        <button type="button" class="flex min-h-control w-full cursor-pointer flex-col items-start gap-0.5 rounded-control border border-line bg-surface px-2 py-1 text-left text-copy hover:bg-primary-soft" :class="{ 'border-primary': document }" @click="isOpen = true">
            <span class="text-caption text-muted">{{ label }}<span v-if="required" class="ml-0.5 text-danger" aria-hidden="true">*</span></span>
            <span v-if="document" class="text-note"><strong class="mr-2">{{ document }}</strong>{{ name }}</span>
            <span v-else class="text-note text-muted">{{ empty ?? 'Clic para buscar un funcionario' }}</span>
        </button>
        <DmPersonDialog v-if="isOpen" :title="label" source="employees" :url="url ?? employees().url" :clear-label="document ? 'Quitar' : undefined" @choose="choose" @close="isOpen = false"></DmPersonDialog>
    </div>
</template>
