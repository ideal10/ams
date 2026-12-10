<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { router, useHttp } from '@inertiajs/vue3';
import { apply, dismiss, preview, proposals, restoreDismissed } from '@/actions/App/Admin/Http/Controllers/PropertyHealthController';
import type { PropertyHealthFinding, RepairPreviewResult, RepairProposal } from '@/admin/types/PropertyHealth';

const { tenantId, checkKey, finding, hasRepairs } = defineProps<{
    tenantId: string;
    checkKey: string;
    finding: PropertyHealthFinding;
    hasRepairs: boolean;
}>();

interface ReviewForm {
    repair: string;
    subject_id: string;
    params: Record<string, string>;
    reason: string;
    confirmation: string;
}

const loader = useHttp<Record<string, never>, { proposals: RepairProposal[] }>({});
const previewHttp = useHttp<ReviewForm, RepairPreviewResult>({ repair: '', subject_id: '', params: {}, reason: '', confirmation: '' });
const applyHttp = useHttp<ReviewForm, { run_id: string }>({ repair: '', subject_id: '', params: {}, reason: '', confirmation: '' });
const dismissHttp = useHttp<{ subject_id: string; reason: string }, { dismissed: boolean }>({ subject_id: '', reason: '' });
const restoreHttp = useHttp<{ subject_id: string }, { dismissed: boolean }>({ subject_id: '' });

const options = ref<RepairProposal[] | null>(null);
const selected = ref<string | null>(null);
const values = reactive<Record<string, string>>({});
const previewed = ref<RepairPreviewResult | null>(null);
const reason = ref('');
const confirmation = ref('');
const dismissReason = ref('');
const isDismissed = computed(() => finding.dismissal != null);
const current = computed(() => options.value?.find((proposal) => proposal.key === selected.value) ?? null);
const errors = computed(() => [previewHttp.errors, applyHttp.errors, dismissHttp.errors, restoreHttp.errors].flatMap((e) => Object.values(e as Record<string, string>)));

function load() {
    if (options.value !== null || !hasRepairs) {
        return;
    }

    loader.get(proposals({ tenant: tenantId, check: checkKey }, { query: { subject_id: finding.subject_id } }).url, {
        onSuccess: (response) => {
            options.value = response.proposals;
        },
    });
}

function choose(proposal: RepairProposal) {
    selected.value = proposal.key;
    previewed.value = null;
    Object.keys(values).forEach((key) => delete values[key]);
    proposal.fields.forEach((field) => {
        values[field.name] = field.value ?? '';
    });
}

function payload(form: ReviewForm) {
    form.repair = selected.value ?? '';
    form.subject_id = finding.subject_id;
    form.params = { ...values };
}

function runPreview() {
    payload(previewHttp);
    previewHttp.post(preview({ tenant: tenantId, check: checkKey }).url, {
        onSuccess: (response) => {
            previewed.value = response;
            confirmation.value = '';
        },
    });
}

function runApply() {
    payload(applyHttp);
    applyHttp.reason = reason.value;
    applyHttp.confirmation = confirmation.value;
    applyHttp.post(apply({ tenant: tenantId, check: checkKey }).url, {
        onSuccess: () => router.reload(),
    });
}

function runDismiss() {
    dismissHttp.subject_id = finding.subject_id;
    dismissHttp.reason = dismissReason.value;
    dismissHttp.post(dismiss({ tenant: tenantId, check: checkKey }).url, { onSuccess: () => router.reload() });
}

function runRestore() {
    restoreHttp.subject_id = finding.subject_id;
    restoreHttp.delete(restoreDismissed({ tenant: tenantId, check: checkKey }).url, { onSuccess: () => router.reload() });
}

function show(value: unknown): string {
    return value === null || value === undefined || value === '' ? '—' : String(value);
}

load();
</script>

<template>
    <div class="card card-body bg-body-tertiary">
        <div v-if="errors.length" class="alert alert-danger py-2">
            <div v-for="message in errors" :key="message">{{ message }}</div>
        </div>

        <template v-if="isDismissed">
            <p class="mb-1">
                <strong>Dismissed</strong> by {{ finding.dismissal?.admin_name }}: {{ finding.dismissal?.reason }}
            </p>
            <p v-if="finding.dismissal?.changed_since" class="text-warning mb-2">
                The row has changed since it was dismissed. Restore it to review it again.
            </p>
            <div><button type="button" class="btn btn-outline-primary btn-sm" :disabled="restoreHttp.processing" @click="runRestore">Restore to the findings list</button></div>
        </template>

        <template v-else>
            <h6>What do you want to do?</h6>
            <p class="text-body-secondary small">Nothing is changed unless you preview a correction and confirm it. Leaving this panel closed changes nothing.</p>

            <div v-if="hasRepairs && options === null" class="text-body-secondary mb-2">Loading options...</div>

            <div v-for="proposal in options ?? []" :key="proposal.key" class="form-check mb-2">
                <input :id="`${finding.subject_id}-${proposal.key}`" class="form-check-input" type="radio" :name="`repair-${finding.subject_id}`" :checked="selected === proposal.key" @change="choose(proposal)">
                <label class="form-check-label" :for="`${finding.subject_id}-${proposal.key}`">
                    <strong>{{ proposal.label }}</strong>
                    <span class="d-block text-body-secondary small">{{ proposal.description }}</span>
                </label>
            </div>

            <div v-if="current" class="ms-4 mb-3">
                <div v-for="field in current.fields" :key="field.name" class="mb-2">
                    <label class="form-label mb-1" :for="`${finding.subject_id}-${field.name}`">
                        {{ field.label }}<span v-if="field.required" class="text-danger"> *</span>
                    </label>
                    <select v-if="field.type === 'select'" :id="`${finding.subject_id}-${field.name}`" v-model="values[field.name]" class="form-select form-select-sm" @change="previewed = null">
                        <option value="">{{ field.required ? 'Choose...' : 'Use the default' }}</option>
                        <option v-for="option in field.options" :key="option.value" :value="option.value">{{ option.label }}</option>
                    </select>
                    <input v-else :id="`${finding.subject_id}-${field.name}`" v-model="values[field.name]" type="text" class="form-control form-control-sm" @input="previewed = null">
                    <div v-if="field.help" class="form-text">{{ field.help }}</div>
                    <button v-if="field.suggestion" type="button" class="btn btn-link btn-sm p-0" @click="values[field.name] = field.suggestion!; previewed = null">
                        Use the suggestion ({{ field.suggestion }})
                    </button>
                </div>

                <button type="button" class="btn btn-outline-primary btn-sm" :disabled="previewHttp.processing" @click="runPreview">Preview the change</button>
            </div>

            <div v-if="previewed" class="border rounded p-3 mb-3 bg-body">
                <h6>This is exactly what would change</h6>
                <ul class="mb-2">
                    <li v-for="(count, table) in previewed.counts" :key="table">
                        <code>{{ table }}</code>: {{ count.updated }} updated, {{ count.created }} created, {{ count.deleted }} deleted
                    </li>
                </ul>

                <table class="table table-sm mb-2">
                    <thead><tr><th>Row</th><th>Change</th><th>Before</th><th>After</th></tr></thead>
                    <tbody>
                        <tr v-for="change in previewed.changes" :key="`${change.table}:${change.id}`">
                            <td><code>{{ change.table }}</code><div class="small"><code>{{ change.id }}</code></div></td>
                            <td>{{ change.operation }}</td>
                            <td><div v-for="(value, column) in change.before ?? {}" :key="column"><strong>{{ column }}</strong>: {{ show(value) }}</div></td>
                            <td><div v-for="(value, column) in change.after ?? {}" :key="column"><strong>{{ column }}</strong>: {{ show(value) }}</div></td>
                        </tr>
                    </tbody>
                </table>
                <p v-if="previewed.truncated" class="text-body-secondary small">Only the first 50 changes are listed; the counts above are complete.</p>

                <label class="form-label mb-1" :for="`${finding.subject_id}-reason`">Why is this correction needed?</label>
                <textarea :id="`${finding.subject_id}-reason`" v-model="reason" class="form-control form-control-sm mb-2" rows="2"></textarea>

                <label class="form-label mb-1" :for="`${finding.subject_id}-token`">
                    To confirm, type <code>{{ previewed.token }}</code>
                </label>
                <input :id="`${finding.subject_id}-token`" v-model="confirmation" type="text" class="form-control form-control-sm mb-2" autocomplete="off">

                <button type="button" class="btn btn-danger btn-sm" :disabled="applyHttp.processing || confirmation.trim().toUpperCase() !== previewed.token" @click="runApply">
                    Apply this correction
                </button>
                <span class="ms-2 text-body-secondary small">It is stored with a snapshot and can be reverted from the correction history.</span>
            </div>

            <hr>
            <h6>Or leave it as it is</h6>
            <div class="input-group input-group-sm" style="max-width: 40rem;">
                <input v-model="dismissReason" type="text" class="form-control" placeholder="Why is this fine to leave? (hides it from the list)">
                <button type="button" class="btn btn-outline-secondary" :disabled="dismissHttp.processing" @click="runDismiss">Dismiss</button>
            </div>
        </template>
    </div>
</template>
