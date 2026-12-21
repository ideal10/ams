<script setup lang="ts">
/**
 * One command runner run: what ran, who ran it, and its output, refreshed
 * every second until the run finishes.
 */
import { Link, usePoll } from '@inertiajs/vue3';
import { watch } from 'vue';
import { index } from '@/actions/App/Http/Controllers/AdminCommandRunController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import BackLink from '@/admin/components/BackLink.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import type { AdminCommandRun } from '@/admin/types/models/AdminCommandRun';
import { formatRunTime, runStatusLabels, runStatusStyles } from './status';

const props = defineProps<{ run: AdminCommandRun }>();

const { stop } = usePoll(1000, { only: ['run'] }, { autoStart: !props.run.finished });
watch(() => props.run.finished, (finished) => finished && stop());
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

        <h2 class="mb-2 text-lg font-bold text-slate-900">{{ run.kind === 'artisan' ? __('Comando') : 'PHP' }}</h2>
        <pre class="mb-6 overflow-x-auto rounded-xl border border-slate-200 bg-slate-50 p-4 text-sm"><code>{{ run.kind === 'artisan' ? run.summary : run.code }}</code></pre>

        <h2 class="mb-2 text-lg font-bold text-slate-900">{{ __('Salida') }}</h2>
        <pre class="max-h-[70vh] overflow-auto whitespace-pre-wrap rounded-xl bg-slate-900 p-4 text-sm text-slate-100"><code>{{ run.output || (run.finished ? __('(sin salida)') : '…') }}</code></pre>
    </AdminLayout>
</template>
