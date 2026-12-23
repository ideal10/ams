<script setup lang="ts">
import { computed, onMounted, reactive, ref } from 'vue';
import { router } from '@inertiajs/vue3';
import { UiAlert, UiBadge, UiButton, UiCombobox, UiDateInput, UiDetails, UiFilters, UiFormGrid, UiFormRow, UiInput, UiModal, UiPagination, UiSelect, UiTable, type UiColumn, type UiTone } from '@ideal10/stylebook';
import DocumentManagement from '@/office/layouts/DocumentManagement.vue';
import { useArchiveRequest, type Written } from '@/office/composables/useArchiveRequest';
import { useMessages } from '@/office/composables/useMessages';
import { usePermissions } from '@/office/composables/usePermissions';
import { shortDate } from '@/office/formatting/archive';
import { index as moduleIndex } from '@/routes/office/document_management';
import * as routes from '@/routes/office/document_management/loans';
import type { ArchiveLoan, LoanStatus, Paged, Person } from '@/office/types/documentManagement';

/** Who has each paper file, with the windows to ask for one and to attend a request. */
const props = defineProps<{ loans: Paged<ArchiveLoan>; filters: { search: string; status: string }; statuses: Record<string, string>; overdue: number; file: string }>();

const TONES: Record<LoanStatus, UiTone> = { requested: 'warning', delivered: 'neutral', overdue: 'danger', returned: 'success', rejected: 'danger' };

const COLUMNS: UiColumn[] = [
    { key: 'number', label: 'Préstamo', align: 'center', nowrap: true },
    { key: 'file', label: 'Expediente', secondary: 'subject' },
    { key: 'borrower_name', label: 'Funcionario' },
    { key: 'reason', label: 'Motivo' },
    { key: 'delivered_at', label: 'Entregado', format: (value: string | null) => shortDate(value), align: 'center', nowrap: true },
    { key: 'due_on', label: 'Devolver el', format: (value: string | null) => shortDate(value), align: 'center', nowrap: true },
    { key: 'status_label', label: 'Estado', align: 'center' },
];

const { can } = usePermissions();
const messages = useMessages();
const { busy, get, send } = useArchiveRequest();
const canRequest = can('document_management.archive_loans.create');
const canManage = can('document_management.archive_loans.manage');

const form = reactive({ ...props.filters });

function clear() {
    Object.assign(form, { search: '', status: '' });
    search();
}

function chooseStatus(status: string | number | boolean) {
    form.status = String(status);
    search();
}

function search(page = 1) {
    router.get(routes.index().url, Object.fromEntries(Object.entries({ ...form, page: page > 1 ? String(page) : '' }).filter(([, value]) => value !== '')), { preserveState: true, replace: true });
}

// The window that asks for a file.

interface LoanOptions { today: string; own_identification: string; people: Person[] }

interface LendableFile { number: string; subject: string; series: string; lent_until: string | null }

const isAsking = ref(false);
const options = ref<LoanOptions | null>(null);
/** null until the first search answers. */
const files = ref<LendableFile[] | null>(null);
const request = reactive({ file: '', borrower: '', due_on: '', reason: '' });
let searches = 0;

const fileOptions = computed(() => (files.value ?? []).map(({ number, subject, series, lent_until: until }) => ({ value: number, detail: `${subject} · ${series}`, warning: until ? `Prestado hasta el ${shortDate(until)}` : '' })));
const comboboxFiles = computed(() => fileOptions.value.map(({ value, detail, warning }) => ({ value, label: value, description: warning ? `${detail} · ${warning}` : detail })));
const chosenFile = computed(() => comboboxFiles.value.find(({ value }) => value === request.file.trim()));
const statusOptions = computed(() => [{ value: '', label: 'Todos' }, ...Object.entries(props.statuses).map(([value, label]) => ({ value, label }))]);
const people = computed(() => (options.value?.people ?? []).map(({ identification_number: value, name: label }) => ({ value, label })));
const loanDetails = computed(() => {
    const loan = opened.value;
    if (!loan) {
        return [];
    }

    return [
        { label: 'Expediente', value: `${loan.file} ${loan.subject}`, wide: true },
        { label: 'Dependencia', value: loan.dependency_name },
        { label: 'Funcionario', value: loan.borrower_name },
        { label: 'Motivo', value: loan.reason, wide: true },
        { label: 'Solicitado', value: `${loan.requested_at} · ${loan.requested_by}` },
        ...(loan.delivered_at ? [{ label: 'Entregado', value: `${loan.delivered_at} · ${loan.delivered_by} · ${loan.folios} folios` }] : []),
        ...(!canAttend.value || loan.status !== 'requested' ? [{ label: 'Devolver el', value: shortDate(loan.due_on) }] : []),
        ...(loan.finished_at ? [{ label: loan.status_label, value: `${loan.finished_at} · ${loan.finished_by}${loan.note ? ` · ${loan.note}` : ''}`, wide: true }] : []),
    ];
});

async function searchFiles(text: string) {
    const current = ++searches;
    const answer = await get<{ files: LendableFile[] }>(routes.files().url, { search: text }, true);
    // A newer search is on its way.
    if (answer && current === searches) {
        files.value = answer.files;
    }
}

async function ask(file = '') {
    if (!options.value) {
        const answer = await get<LoanOptions>(routes.options().url);
        if (!answer) {
            return;
        }
        options.value = answer;
        request.borrower = answer.own_identification;
    }
    request.file = file;
    searchFiles(file);
    isAsking.value = true;
}

async function store() {
    if (Object.values(request).some((value) => !value.trim())) {
        messages.alert('Complete el expediente, el funcionario, la fecha y el motivo.');
        return;
    }
    if (await finish(await send(routes.store(), { ...request, file: request.file.trim() }))) {
        isAsking.value = false;
        Object.assign(request, { file: '', reason: '', due_on: '' });
    }
}

// The window of a loan.

const opened = ref<ArchiveLoan | null>(null);
const dueOn = ref('');
const note = ref('');
const canAttend = computed(() => canManage && opened.value !== null && opened.value.can_attend);
const isOut = computed(() => opened.value !== null && ['delivered', 'overdue'].includes(opened.value.status));

function open(loan: ArchiveLoan) {
    opened.value = loan;
    dueOn.value = loan.due_on;
    note.value = '';
}

async function attend(answer: Promise<Written | null>) {
    if (await finish(await answer)) {
        opened.value = null;
    }
}

const deliver = (loan: ArchiveLoan) => attend(send(routes.deliver(loan.number), { due_on: dueOn.value }));
const receive = (loan: ArchiveLoan) => attend(send(routes.receive(loan.number), { note: note.value }));

async function refuse(loan: ArchiveLoan) {
    const reason = await messages.ask(canAttend.value ? '¿Rechazar la solicitud?' : '¿Retirar la solicitud?', 'Motivo', { button: canAttend.value ? 'Rechazar' : 'Retirar' });
    if (reason) {
        attend(send((canAttend.value ? routes.reject : routes.withdraw)(loan.number), { reason }));
    }
}

/** Shows the answer and refreshes the list, without leaving the page or its filters. */
async function finish(answer: Written | null): Promise<boolean> {
    if (answer) {
        await messages.success(answer.message);
        router.reload({ only: ['loans', 'overdue'] });
    }

    return answer !== null;
}

onMounted(() => {
    if (props.file && canRequest) {
        ask(props.file);
    }
});
</script>

<template>
    <DocumentManagement title="Préstamos" :back-href="moduleIndex().url" :enable-create="canRequest" @create="ask()">
        <UiFilters @search="search()" @clear="clear">
            <UiInput id="loan-search" v-model="form.search" type="search" class="ui-span-2" label="Buscar" placeholder="N° de préstamo o expediente, asunto o funcionario"></UiInput>
            <UiSelect id="loan-status" label="Estado" :model-value="form.status" :options="statusOptions" @update:model-value="chooseStatus"></UiSelect>
        </UiFilters>

        <h2 class="text-note font-semibold text-copy">Resultados: {{ loans.total }}</h2>
        <UiAlert v-if="overdue" tone="danger">Vencidos sin devolver: {{ overdue }}.</UiAlert>
        <UiAlert v-else tone="info">Abra un préstamo con doble clic para ver el detalle, imprimirlo o atenderlo.</UiAlert>
        <UiTable fill openable open-text="Doble clic para abrirlo" :columns="COLUMNS" :rows="loans.rows" empty="No hay préstamos." @open="open">
            <template #cell-status_label="{ row }"><UiBadge :tone="TONES[row.status as LoanStatus]" :label="row.status_label"></UiBadge></template>
        </UiTable>
        <UiPagination v-if="loans.pages > 1" :page="loans.page" :pages="loans.pages" @change="search"></UiPagination>

        <template #dialogs>
            <UiModal v-if="options" :model-value="isAsking" size="lg" title="Solicitar préstamo" @update:model-value="isAsking = $event">
                <div class="flex flex-col gap-gap">
                    <UiAlert tone="info">Solo expedientes con papel. Para otra persona lo registra quien custodia el expediente.</UiAlert>
                    <UiFormGrid :columns="2">
                        <UiCombobox
                            id="new-file" v-model="request.file" class="ui-span-full" label="Expediente" required remote :options="comboboxFiles" :loading="files === null"
                            placeholder="Busque por número, asunto, serie o tercero" :hint="chosenFile?.description ?? ''" @search="searchFiles"
                        ></UiCombobox>
                        <UiSelect id="new-borrower" v-model="request.borrower" label="Para" required placeholder="Seleccione" :options="people"></UiSelect>
                        <UiDateInput id="new-due" v-model="request.due_on" label="Devolver el" required :min="options.today"></UiDateInput>
                        <UiInput id="new-reason" v-model="request.reason" class="ui-span-full" label="Para qué" required maxlength="300"></UiInput>
                    </UiFormGrid>
                </div>
                <template #footer><UiButton variant="primary" icon="check" label="Solicitar" :disabled="busy" @click="store"></UiButton></template>
            </UiModal>

            <UiModal :model-value="opened !== null" size="lg" :title="`Préstamo ${opened?.number ?? ''}`" @update:model-value="opened = null">
                <div v-if="opened" class="flex flex-col gap-gap">
                    <UiDetails :items="loanDetails"></UiDetails>
                    <UiFormRow v-if="canAttend && (isOut || opened.status === 'requested')">
                        <UiDateInput v-if="opened.status === 'requested'" id="attend-due" v-model="dueOn" label="Devolver el" required></UiDateInput>
                        <UiInput v-else id="attend-note" v-model="note" class="ui-span-2" label="Cómo se devuelve" maxlength="300" placeholder="Opcional: faltantes o daños"></UiInput>
                    </UiFormRow>
                </div>
                <template v-if="opened" #footer>
                    <UiButton v-if="opened.status === 'requested' && (canAttend || (canRequest && opened.is_own))" variant="danger-outline" icon="ban" :label="canAttend ? 'Rechazar' : 'Retirar'" :disabled="busy" @click="refuse(opened)"></UiButton>
                    <UiButton v-if="opened.status !== 'rejected'" icon="print" label="PDF" as="a" target="_blank" :href="routes.pdf(opened.number).url"></UiButton>
                    <UiButton v-if="canAttend && opened.status === 'requested'" variant="primary" icon="send" label="Entregar" :disabled="busy || !dueOn" @click="deliver(opened)"></UiButton>
                    <UiButton v-if="canAttend && isOut" variant="primary" icon="check" label="Recibir devolución" :disabled="busy" @click="receive(opened)"></UiButton>
                </template>
            </UiModal>
        </template>
    </DocumentManagement>
</template>
