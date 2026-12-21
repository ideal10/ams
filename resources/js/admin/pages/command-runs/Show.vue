<script setup lang="ts">
import { router, usePoll } from '@inertiajs/vue3';
import { watch } from 'vue';
import Layout from '@/admin/layouts/Default.vue';
import type { AdminCommandRun } from '@/admin/types/models/AdminCommandRun';
import { index } from '@/actions/App/Http/Controllers/AdminCommandRunController';

const props = defineProps<{ run: AdminCommandRun }>();

// Refresh the output every second until the run finishes.
const { stop } = usePoll(1000, { only: ['run'] }, { autoStart: !props.run.finished });
watch(() => props.run.finished, (finished) => finished && stop());

const statusClass: Record<string, string> = {
    queued: 'text-bg-secondary',
    running: 'text-bg-info',
    succeeded: 'text-bg-success',
    failed: 'text-bg-danger',
};
</script>

<template>
    <Layout :title="`Command run #${run.id}`">
        <div class="mb-3 d-flex gap-2">
            <button type="button" class="btn btn-outline-secondary" @click="router.get(index())">Back</button>
            <button type="button" class="btn btn-outline-primary" @click="router.get(index({ query: { rerun: run.id } }))">Run again…</button>
        </div>

        <dl class="row">
            <dt class="col-sm-2">Status</dt>
            <dd class="col-sm-10">
                <span class="badge" :class="statusClass[run.status]">{{ run.status }}</span>
                <span v-if="run.exit_code !== null" class="ms-2">exit {{ run.exit_code }}</span>
            </dd>
            <dt class="col-sm-2">By</dt>
            <dd class="col-sm-10">{{ run.user?.name ?? '' }} ({{ run.user?.username ?? 'deleted user' }})</dd>
            <dt class="col-sm-2">Tenant</dt>
            <dd class="col-sm-10">{{ run.tenant ? `${run.tenant.name} (${run.tenant.id})` : 'None (central)' }}</dd>
            <dt class="col-sm-2">Started</dt>
            <dd class="col-sm-10">{{ run.started_at ? $print.dates.timestamp(run.started_at) : 'waiting for a queue worker' }}</dd>
            <dt class="col-sm-2">Finished</dt>
            <dd class="col-sm-10">{{ run.finished_at ? $print.dates.timestamp(run.finished_at) : '' }}</dd>
        </dl>

        <h4>{{ run.kind === 'artisan' ? 'Command' : 'PHP' }}</h4>
        <pre class="bg-body-tertiary p-3 border rounded"><code>{{ run.kind === 'artisan' ? run.summary : run.code }}</code></pre>

        <h4>Output</h4>
        <pre class="bg-dark text-light p-3 rounded" style="max-height: 70vh; white-space: pre-wrap;"><code>{{ run.output || (run.finished ? '(no output)' : '…') }}</code></pre>
    </Layout>
</template>
