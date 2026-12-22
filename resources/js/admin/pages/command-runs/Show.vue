<script setup lang="ts">
/**
 * One command runner run: what ran, who ran it, and its output, refreshed
 * every second until the run finishes. A script's output is split by line
 * (its `$ artisan <line>` headers): each line is a collapsible section marked
 * OK, Falló or Omitido.
 */
import { Link, usePoll } from '@inertiajs/vue3';
import { computed, watch } from 'vue';
import { index } from '@/actions/App/Http/Controllers/AdminCommandRunController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import BackLink from '@/admin/components/BackLink.vue';
import { scriptSteps, type ScriptStepStatus } from '@/admin/components/command-runner/script';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import type { AdminCommandRun } from '@/admin/types/models/AdminCommandRun';
import { formatRunTime, runStatusLabels, runStatusStyles } from './status';

const props = defineProps<{ run: AdminCommandRun }>();

const { stop } = usePoll(1000, { only: ['run'] }, { autoStart: !props.run.finished });
watch(() => props.run.finished, (finished) => finished && stop());

const steps = computed(() => (props.run.kind === 'script'
    ? scriptSteps(props.run.code ?? '', props.run.output ?? '', props.run.finished, props.run.status === 'succeeded')
    : []));

const failedLine = computed(() => steps.value.find((step) => step.status === 'failed')?.line.line ?? null);

const stepLabels: Record<ScriptStepStatus, string> = {
    ok: 'OK',
    failed: 'Falló',
    skipped: 'Omitido',
    running: 'Ejecutando',
    pending: 'Pendiente',
};

const stepStyles: Record<ScriptStepStatus, string> = {
    ok: 'text-emerald-700',
    failed: 'text-red-700',
    skipped: 'text-slate-500',
    running: 'text-sky-700',
    pending: 'text-slate-400',
};

const codeHeading = computed(() => ({ artisan: 'Comando', script: 'Script', php: 'PHP' })[props.run.kind]);
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Ejecución #:id', { id: run.id })" />
        </template>

        <div class="flex flex-wrap items-start justify-between gap-2">
            <BackLink :href="index.url()" />
            <Link :href="index.url({ query: { rerun: run.id } })" class="btn-secondary !px-4 !py-2">
                <AdminIcon name="command-line" class="h-4 w-4" />
                {{ __('Ejecutar de nuevo…') }}
            </Link>
        </div>

        <div class="card mb-6">
            <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-[10rem_minmax(0,1fr)]">
                <dt class="font-semibold text-slate-500">{{ __('Estado') }}</dt>
                <dd>
                    <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold ring-1', runStatusStyles[run.status]]">{{ __(runStatusLabels[run.status]) }}</span>
                    <span v-if="run.exit_code !== null" class="ml-2 text-xs tabular-nums text-slate-500">{{ __('código :code', { code: run.exit_code }) }}</span>
                    <span v-if="failedLine !== null" class="ml-2 text-xs text-red-700">{{ __('falló en la línea :line', { line: failedLine }) }}</span>
                </dd>
                <dt class="font-semibold text-slate-500">{{ __('Por') }}</dt>
                <dd class="text-slate-900">{{ run.user?.name ?? '' }} ({{ run.user?.username ?? __('usuario eliminado') }})</dd>
                <dt class="font-semibold text-slate-500">{{ __('Tenant') }}</dt>
                <dd class="text-slate-900">{{ run.tenant ? `${run.tenant.name} (${run.tenant.id})` : __('Ninguno (central)') }}</dd>
                <dt class="font-semibold text-slate-500">{{ __('Comienzo') }}</dt>
                <dd class="tabular-nums text-slate-900">{{ run.started_at ? formatRunTime(run.started_at) : __('esperando un worker de la cola') }}</dd>
                <dt class="font-semibold text-slate-500">{{ __('Fin') }}</dt>
                <dd class="tabular-nums text-slate-900">{{ formatRunTime(run.finished_at) }}</dd>
            </dl>
        </div>

        <h2 class="mb-2 text-lg font-bold text-slate-900">{{ __(codeHeading) }}</h2>
        <pre class="mb-6 overflow-x-auto rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm"><code>{{ run.kind === 'artisan' ? run.summary : run.code }}</code></pre>

        <template v-if="run.kind === 'script'">
            <h2 class="mb-2 text-lg font-bold text-slate-900">{{ __('Salida por línea') }}</h2>
            <div class="mb-6 space-y-2">
                <details v-for="step in steps" :key="step.line.line" class="group rounded-xl border border-slate-200 bg-white px-4 py-2.5" :open="step.status === 'failed' || step.status === 'running'">
                    <summary class="flex cursor-pointer list-none items-center gap-3 text-sm">
                        <AdminIcon name="chevron-down" class="h-4 w-4 shrink-0 -rotate-90 text-slate-400 transition group-open:rotate-0" />
                        <span :class="['w-24 shrink-0 font-bold', stepStyles[step.status]]">{{ __(stepLabels[step.status]) }}</span>
                        <code class="min-w-0 truncate font-mono text-xs text-slate-700">{{ step.line.text }}</code>
                        <span class="ml-auto shrink-0 text-xs tabular-nums text-slate-500">{{ __('línea :line', { line: step.line.line }) }}</span>
                    </summary>
                    <pre class="mt-2.5 max-h-[50vh] overflow-auto whitespace-pre-wrap rounded-lg bg-slate-900 p-3 text-xs text-slate-100"><code>{{ step.output || (step.status === 'skipped' ? __('No se ejecutó: la línea :line falló.', { line: failedLine ?? '?' }) : step.status === 'pending' ? __('Todavía no se ejecuta.') : __('(sin salida)')) }}</code></pre>
                </details>
            </div>

            <details class="mb-6">
                <summary class="cursor-pointer text-sm font-semibold text-slate-600">{{ __('Salida completa') }}</summary>
                <pre class="mt-2 max-h-[70vh] overflow-auto whitespace-pre-wrap rounded-xl bg-slate-900 p-4 text-sm text-slate-100"><code>{{ run.output || (run.finished ? __('(sin salida)') : '…') }}</code></pre>
            </details>
        </template>

        <template v-else>
            <h2 class="mb-2 text-lg font-bold text-slate-900">{{ __('Salida') }}</h2>
            <pre class="max-h-[70vh] overflow-auto whitespace-pre-wrap rounded-xl bg-slate-900 p-4 text-sm text-slate-100"><code>{{ run.output || (run.finished ? __('(sin salida)') : '…') }}</code></pre>
        </template>
    </AdminLayout>
</template>
