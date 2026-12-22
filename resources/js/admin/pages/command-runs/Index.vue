<script setup lang="ts">
/**
 * Sistema → Ejecutar comandos: runs a script of artisan commands (the
 * default: one per line, in order, stopping at the first that fails), a
 * single artisan command or a PHP script on the server through the queue
 * (AdminCommandRunController), and lists every run. Only reachable when the
 * runner is enabled for this user (EnsureCommandRunnerIsAvailable); each run
 * asks for the user's password.
 *
 * The script editor (CodeMirror) is loaded on demand; its side panel writes
 * tenant ids, entity slugs, feature names and templates at the cursor.
 * `?tenant=<id>` (Tenants → "Usar en un script") starts a script for that
 * tenant.
 */
import { Link, router, useForm } from '@inertiajs/vue3';
import { computed, defineAsyncComponent, h, ref } from 'vue';
import { show, store } from '@/actions/App/Http/Controllers/AdminCommandRunController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import InsertPanel from '@/admin/components/command-runner/InsertPanel.vue';
import { scriptLines } from '@/admin/components/command-runner/script';
import PageHeader from '@/admin/components/PageHeader.vue';
import InputError from '@/admin/components/form/InputError.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';
import { openRow } from '@/admin/lib/admin';
import { useTrans } from '@/admin/lib/i18n';
import type { AdminCommandKind, AdminCommandRun, CommandHelp, ScriptVocabulary } from '@/admin/types/models/AdminCommandRun';
import type { LengthAwarePaginator } from '@/shared/types/Pagination';
import { formatRunTime, runStatusLabels, runStatusStyles } from './status';

const CommandScriptEditor = defineAsyncComponent({
    loader: () => import('@/admin/components/command-runner/CommandScriptEditor.vue'),
    loadingComponent: { render: () => h('div', { class: 'min-h-[22rem] px-6 py-5 font-mono text-sm text-slate-500' }, '…') },
});

const props = defineProps<{
    runs: LengthAwarePaginator<AdminCommandRun>;
    commands: { name: string; description: string }[];
    help: CommandHelp[];
    tenants: { id: string; name: string }[];
    entities: { slug: string; name: string; tenant_id: string | null }[];
    features: { value: string; label: string }[];
    tenant: { id: string; name: string } | null;
    rerun: { kind: AdminCommandKind; command: string | null; arguments: string | null; code: string | null; tenant_id: string | null; script: string | null } | null;
}>();

const __ = useTrans();

const form = useForm({
    kind: (props.rerun?.kind ?? 'script') as AdminCommandKind,
    script: props.rerun?.script ?? (props.tenant ? `# ${props.tenant.name}\ntenants:feature --tenant=${props.tenant.id}\n` : ''),
    command: props.rerun?.command ?? '',
    arguments: props.rerun?.arguments ?? '',
    code: props.rerun?.kind === 'php' ? (props.rerun.code ?? '') : '',
    tenant_id: props.rerun?.tenant_id ?? '',
    password: '',
});

const vocabulary = computed<ScriptVocabulary>(() => ({ help: props.help, tenants: props.tenants, entities: props.entities, features: props.features }));
const description = computed(() => props.commands.find((command) => command.name === form.command)?.description ?? '');

const editor = ref<{ insert: (text: string) => void; insertLines: (lines: string[]) => void } | null>(null);
const cursor = ref({ line: 1, atEnd: true });
const templateTenant = ref<string | null>(props.tenant?.id ?? /--tenant=(\S+)/.exec(form.script)?.[1] ?? null);

const lineCount = computed(() => (form.script === '' ? 0 : form.script.replace(/\n$/, '').split(/\r\n|\r|\n/).length));
const commandCount = computed(() => scriptLines(form.script).length);

/** The server's errors for each script line (`script.<line>`). */
const lineErrors = computed<Record<number, string>>(() => {
    const found: Record<number, string> = {};

    for (const [key, message] of Object.entries(form.errors as Record<string, string | undefined>)) {
        const line = /^script\.(\d+)$/.exec(key)?.[1];

        if (line && message) {
            found[Number(line)] = message;
        }
    }

    return found;
});
const scriptErrors = computed(() => {
    const lines = Object.entries(lineErrors.value).map(([line, message]) => __('Línea :line: :message', { line, message }));

    return lines.length ? lines : (form.errors.script ? [form.errors.script] : []);
});

const runLabel = computed(() => {
    if (form.kind !== 'script') {
        return __('Ejecutar');
    }

    return commandCount.value === 1 ? __('Ejecutar 1 comando') : __('Ejecutar :count comandos', { count: commandCount.value });
});

function submit(): void {
    form.transform((data) => ({
        kind: data.kind,
        password: data.password,
        ...(data.kind === 'script' ? { script: data.script } : {}),
        ...(data.kind === 'artisan' ? { command: data.command, arguments: data.arguments } : {}),
        ...(data.kind === 'php' ? { code: data.code, tenant_id: data.tenant_id || null } : {}),
    })).post(store.url(), { onFinish: () => form.reset('password') });
}

const kinds: { value: AdminCommandKind; label: string }[] = [
    { value: 'script', label: 'Script de comandos' },
    { value: 'artisan', label: 'Comando artisan' },
    { value: 'php', label: 'Script PHP' },
];

const kindDescriptions: Record<AdminCommandKind, string> = {
    script: 'Un comando artisan por línea. Se ejecutan en orden en una sola ejecución y se detienen en el primero que falle. Las líneas con # son comentarios.',
    artisan: 'Un comando de la aplicación con sus argumentos.',
    php: 'Código PHP en una copia arrancada de la aplicación.',
};
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Ejecutar comandos')" />
        </template>

        <form class="mb-8 space-y-5" @submit.prevent="submit">
            <div class="flex flex-col gap-4 lg:flex-row lg:items-end lg:justify-between">
                <p class="max-w-3xl text-sm text-slate-500">{{ __(kindDescriptions[form.kind]) }} {{ __('Se ejecuta en el servidor como el usuario de la aplicación, a través de la cola.') }}</p>
                <div role="tablist" :aria-label="__('Tipo')" class="inline-flex shrink-0 gap-1 rounded-xl bg-slate-200/70 p-1">
                    <button
                        v-for="kind in kinds"
                        :key="kind.value"
                        type="button"
                        role="tab"
                        :aria-selected="form.kind === kind.value ? 'true' : 'false'"
                        :class="['rounded-lg px-3.5 py-2 text-sm font-semibold transition', form.kind === kind.value ? 'bg-white text-slate-900 shadow-sm' : 'text-slate-600 hover:text-slate-900']"
                        @click="form.kind = kind.value"
                    >
                        {{ __(kind.label) }}
                    </button>
                </div>
            </div>

            <div v-if="form.kind === 'script'" class="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div class="min-w-0 space-y-3">
                    <div class="overflow-hidden rounded-2xl bg-slate-900 shadow-xl shadow-slate-900/20">
                        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-800 px-4 py-2.5 text-xs text-slate-400">
                            <span>{{ __('script · :lines líneas · :commands comandos', { lines: lineCount, commands: commandCount }) }}</span>
                            <span>{{ __('Ctrl+Espacio sugerencias · pase el cursor para ayuda') }}</span>
                        </div>
                        <CommandScriptEditor
                            ref="editor"
                            v-model="form.script"
                            :vocabulary="vocabulary"
                            :line-errors="lineErrors"
                            @cursor="cursor = $event"
                        />
                    </div>
                    <ul v-if="scriptErrors.length" class="space-y-1 text-sm text-red-600">
                        <li v-for="error in scriptErrors" :key="error">{{ error }}</li>
                    </ul>
                </div>

                <InsertPanel
                    :vocabulary="vocabulary"
                    :cursor="cursor"
                    :template-tenant="templateTenant"
                    @insert="editor?.insert($event)"
                    @lines="editor?.insertLines($event)"
                    @pick-tenant="templateTenant = $event"
                />
            </div>

            <div v-else-if="form.kind === 'artisan'" class="card grid gap-4 md:grid-cols-[minmax(0,1fr)_minmax(0,2fr)]">
                <div>
                    <label for="command" class="field-label">{{ __('Comando') }}</label>
                    <input id="command" v-model="form.command" list="artisan-commands" class="field-input font-mono" autocomplete="off" spellcheck="false" placeholder="tenants:feature">
                    <datalist id="artisan-commands">
                        <option v-for="command in commands" :key="command.name" :value="command.name">{{ command.description }}</option>
                    </datalist>
                    <InputError :message="form.errors.command" class="mt-2" />
                    <p v-if="description" class="mt-2 text-xs text-slate-500">{{ description }}</p>
                </div>
                <div>
                    <label for="arguments" class="field-label">{{ __('Argumentos y opciones') }}</label>
                    <input id="arguments" v-model="form.arguments" class="field-input font-mono" autocomplete="off" spellcheck="false" placeholder="tenant-settings --tenant=01ABC... --on">
                    <InputError :message="form.errors.arguments" class="mt-2" />
                    <p class="mt-2 text-xs text-slate-500">{{ __('Entre comillas como en una terminal; no se ejecuta ninguna terminal. Siempre se agrega --no-interaction.') }}</p>
                </div>
            </div>

            <div v-else class="card space-y-4">
                <div>
                    <label for="tenant" class="field-label">{{ __('Tenant') }}</label>
                    <select id="tenant" v-model="form.tenant_id" class="field-input">
                        <option value="">{{ __('Ninguno (central)') }}</option>
                        <option v-for="tenant in tenants" :key="tenant.id" :value="tenant.id">{{ tenant.name }} ({{ tenant.id }})</option>
                    </select>
                    <InputError :message="form.errors.tenant_id" class="mt-2" />
                </div>
                <div>
                    <label for="code" class="field-label">PHP</label>
                    <textarea id="code" v-model="form.code" rows="12" class="field-input font-mono text-sm" spellcheck="false" placeholder="echo App\Models\Tenant::count();"></textarea>
                    <InputError :message="form.errors.code" class="mt-2" />
                    <p class="mt-2 text-xs text-slate-500">{{ __('Se ejecuta en una copia arrancada de la aplicación (dentro del tenant, si se elige uno). Imprima lo que quiera ver.') }}</p>
                </div>
            </div>

            <div class="card flex flex-col gap-4 !py-4 sm:flex-row sm:flex-wrap sm:items-end">
                <div class="sm:w-64">
                    <label for="password" class="field-label">{{ __('Confirme con su contraseña') }}</label>
                    <input id="password" v-model="form.password" type="password" class="field-input" autocomplete="current-password" required>
                    <InputError :message="form.errors.password" class="mt-2" />
                </div>
                <button type="submit" class="btn-primary !px-5 !py-3" :disabled="form.processing || (form.kind === 'script' && commandCount === 0)">
                    <AdminIcon name="command-line" class="h-4 w-4" />
                    {{ runLabel }}
                </button>
                <p class="flex-1 text-xs text-slate-500 sm:min-w-56">{{ __('Cada línea recibe --no-interaction. Sin terminal: no se puede encadenar otros programas.') }}</p>
            </div>
        </form>

        <h2 class="mb-3 text-lg font-bold text-slate-900">{{ __('Historial') }}</h2>

        <div class="card relative overflow-x-auto p-0">
            <table class="min-w-full divide-y divide-slate-100">
                <thead class="bg-emerald-50/60">
                    <tr>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">#</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Qué') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Tenant') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Por') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Estado') }}</th>
                        <th class="px-6 py-3 text-left text-xs font-semibold uppercase tracking-wide text-emerald-700">{{ __('Comienzo') }}</th>
                        <th class="px-6 py-3"></th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    <tr v-for="run in runs.data" :key="run.id" class="cursor-pointer hover:bg-emerald-50/40" @dblclick="openRow($event, show.url(run.id))">
                        <td class="px-6 py-4 text-sm tabular-nums text-slate-500">{{ run.id }}</td>
                        <td class="max-w-md break-all px-6 py-4 font-mono text-xs text-slate-900">{{ run.summary }}</td>
                        <td class="px-6 py-4 text-sm text-slate-700">{{ run.tenant?.name ?? '—' }}</td>
                        <td class="px-6 py-4 text-sm text-slate-700">{{ run.user?.username ?? '—' }}</td>
                        <td class="whitespace-nowrap px-6 py-4 text-sm">
                            <span :class="['rounded-full px-2 py-0.5 text-xs font-semibold ring-1', runStatusStyles[run.status]]">{{ __(runStatusLabels[run.status]) }}</span>
                            <span v-if="run.exit_code !== null" class="ml-2 text-xs tabular-nums text-slate-500">{{ __('código :code', { code: run.exit_code }) }}</span>
                        </td>
                        <td class="whitespace-nowrap px-6 py-4 text-sm tabular-nums text-slate-500">{{ formatRunTime(run.started_at) }}</td>
                        <td class="whitespace-nowrap px-6 py-4 text-right text-sm">
                            <Link :href="show.url(run.id)" class="link-arrow text-xs">{{ __('Ver salida') }}</Link>
                        </td>
                    </tr>
                    <tr v-if="!runs.data.length">
                        <td colspan="7" class="px-6 py-10 text-center text-sm text-slate-500">{{ __('Todavía no se ha ejecutado nada.') }}</td>
                    </tr>
                </tbody>
            </table>
        </div>

        <nav v-if="runs.prev_page_url || runs.next_page_url" class="mt-4 flex items-center justify-between text-sm text-slate-500" :aria-label="__('Paginación')">
            <button type="button" class="btn-secondary !px-4 !py-2" :disabled="!runs.prev_page_url" @click="runs.prev_page_url && router.get(runs.prev_page_url)">{{ __('Anterior') }}</button>
            <span class="tabular-nums">{{ __(':from-:to de :total', { from: runs.from ?? 0, to: runs.to ?? 0, total: runs.total }) }}</span>
            <button type="button" class="btn-secondary !px-4 !py-2" :disabled="!runs.next_page_url" @click="runs.next_page_url && router.get(runs.next_page_url)">{{ __('Siguiente') }}</button>
        </nav>
    </AdminLayout>
</template>
