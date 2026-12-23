<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { UiButton, UiInput, UiModal, UiTable } from '@ideal10/stylebook';
import { useArchiveRequest } from '@/office/composables/useArchiveRequest';
import { plain } from '@/office/formatting/archive';
import { employees, parties } from '@/routes/office/mipg/document_management/archive_files';
import type { Person } from '@/office/types/documentManagement';

/**
 * The window that picks a person of Financiero: a third party, searched
 * there, or an employee, filtered here.
 */
const props = defineProps<{ title: string; source: 'parties' | 'employees'; clearLabel?: string; /** Where the people are read from, for another module. */ url?: string }>();
const emit = defineEmits<{ choose: [person: Person | null]; close: [] }>();

const { busy, get } = useArchiveRequest();
const search = ref('');
const people = ref<Person[]>([]);
const columns = [{ key: 'identification_number', label: 'Documento', width: '9rem' }, { key: 'name', label: 'Nombre' }];
let timer: ReturnType<typeof setTimeout> | undefined;

const shown = computed(() => (props.source === 'parties' ? people.value : people.value.filter((person) => plain(`${person.identification_number} ${person.name} ${person.position}`).includes(plain(search.value)))));

async function load() {
    const asked = search.value;
    const answer = await get<{ people: Person[] }>(props.url ?? (props.source === 'parties' ? parties().url : employees().url), { search: asked }, true);
    // A newer search is on its way.
    if (answer && (props.source === 'employees' || asked === search.value)) {
        people.value = answer.people;
    }
}

function type() {
    if (props.source === 'parties') {
        clearTimeout(timer);
        timer = setTimeout(load, 300);
    }
}

onMounted(() => {
    load();
});
onBeforeUnmount(() => clearTimeout(timer));
</script>

<template>
    <UiModal :model-value="true" size="lg" :title="title" @close="emit('close')">
        <div class="flex flex-col gap-gap">
            <div class="flex items-end gap-gap">
                <UiInput v-model="search" class="flex-1" label="Buscar" type="search" placeholder="Documento o nombre" autofocus @update:model-value="type"></UiInput>
                <UiButton v-if="clearLabel" icon="close" :label="clearLabel" @click="emit('choose', null)"></UiButton>
            </div>
            <p class="m-0 text-note text-muted">Clic en una fila para escogerla.</p>
            <UiTable
                :columns="columns" :rows="shown" :row-key="(person: Person) => `${person.identification_number}|${person.position ?? ''}`" clickable
                :empty="busy ? 'Buscando…' : 'Nadie coincide.'" @row-click="emit('choose', $event)"
            >
                <template #cell-identification_number="{ value }"><strong>{{ value }}</strong></template>
                <template #cell-name="{ row }">{{ row.name }}<div v-if="row.position" class="text-note text-muted">{{ row.position }}</div></template>
            </UiTable>
        </div>
    </UiModal>
</template>
