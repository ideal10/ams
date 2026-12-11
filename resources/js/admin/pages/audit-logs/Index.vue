<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { index } from '@/actions/App/Http/Controllers/AuditLogController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import TextDiff from '@/admin/components/TextDiff.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';

/** One entry, as AuditLogController::present() sends it. */
interface LogEntry {
    id: number;
    time: string;
    datetime: string;
    fullTime: string;
    initial: string;
    userName: string;
    event: string;
    eventLabel: string;
    attempted: string;
    module: string | null;
    hasLabel: boolean;
    displayLabel: string | null;
    changedFields: string | null;
    changes: { field: string; before: string | null; after: string | null; long: boolean; truncated: boolean }[];
    ip: string | null;
    userAgent: string | null;
}

type Filters = Partial<Record<'q' | 'user' | 'module' | 'event' | 'from' | 'to', string | number>>;

const props = defineProps<{
    days: { label: string; logs: LogEntry[] }[];
    total: string;
    isEmpty: boolean;
    /** Laravel's pagination markup, or null on a single page. */
    pagination: string | null;
    filters: Filters;
    hasFilters: boolean;
    users: { id: number; name: string }[];
    modules: Record<string, string>;
    events: Record<string, string>;
}>();

// Badge colour per action (kept in this file so Tailwind sees the classes).
const eventStyles: Record<string, string> = {
    created: 'bg-emerald-50 text-emerald-700 ring-emerald-200',
    updated: 'bg-amber-50 text-amber-700 ring-amber-200',
    deleted: 'bg-red-50 text-red-700 ring-red-200',
    published: 'bg-violet-50 text-violet-700 ring-violet-200',
    withdrawn: 'bg-red-50 text-red-700 ring-red-200',
    reordered: 'bg-sky-50 text-sky-700 ring-sky-200',
    login: 'bg-slate-100 text-slate-700 ring-slate-200',
    logout: 'bg-slate-100 text-slate-500 ring-slate-200',
    login_failed: 'bg-red-600 text-white ring-red-600',
};
const form = reactive({
    q: String(props.filters.q ?? ''),
    user: String(props.filters.user ?? ''),
    module: String(props.filters.module ?? ''),
    event: String(props.filters.event ?? ''),
    from: String(props.filters.from ?? ''),
    to: String(props.filters.to ?? ''),
});
const open = ref<Record<number, boolean>>({});

// Actions that only have a new value (no "before" column).
const onlyNew = (log: LogEntry): boolean => ['created', 'published', 'withdrawn'].includes(log.event);

function filter(): void {
    const query = Object.fromEntries(Object.entries(form).filter(([, value]) => value !== ''));
    router.get(index.url(), query);
}

// The pagination is Laravel's markup: follow its links without a full reload.
function followPage(event: MouseEvent): void {
    const link = (event.target as Element | null)?.closest('a[href]');

    if (!link) {
        return;
    }

    event.preventDefault();
    router.visit(link.getAttribute('href') ?? '');
}
</script>

<template>
    <AdminLayout>
        <template #header>
            <PageHeader :title="__('Auditoría')" />
        </template>

        <!-- Filters -->
        <form method="GET" :action="index.url()" class="card mb-6 !p-4" @submit.prevent="filter">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-[minmax(0,2fr)_repeat(3,minmax(0,1fr))_auto]">
                <label class="relative block sm:col-span-2 xl:col-span-1">
                    <span class="sr-only">{{ __('Buscar') }}</span>
                    <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400">
                        <AdminIcon name="magnifying-glass" class="h-4 w-4" />
                    </span>
                    <input v-model="form.q" type="search" name="q" :placeholder="__('Buscar registro, persona o IP…')" class="field-input !py-2.5 pl-10">
                </label>

                <select v-model="form.user" name="user" class="field-input !py-2.5" :aria-label="__('Persona')">
                    <option value="">{{ __('Todas las personas') }}</option>
                    <option v-for="user in users" :key="user.id" :value="String(user.id)">{{ user.name }}</option>
                </select>

                <select v-model="form.module" name="module" class="field-input !py-2.5" :aria-label="__('Sección')">
                    <option value="">{{ __('Todas las secciones') }}</option>
                    <option v-for="(label, key) in modules" :key="key" :value="key">{{ label }}</option>
                </select>

                <select v-model="form.event" name="event" class="field-input !py-2.5" :aria-label="__('Acción')">
                    <option value="">{{ __('Todas las acciones') }}</option>
                    <option v-for="(label, key) in events" :key="key" :value="key">{{ label }}</option>
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="btn-primary !px-5 !py-2.5 flex-1">{{ __('Filtrar') }}</button>
                    <Link v-if="hasFilters" :href="index.url()" class="btn-icon" :title="__('Quitar filtros')">
                        <AdminIcon name="x-mark" class="h-5 w-5" />
                        <span class="sr-only">{{ __('Quitar filtros') }}</span>
                    </Link>
                </div>
            </div>

            <div class="mt-3 flex flex-wrap items-center gap-3 text-sm text-slate-500">
                <label class="flex items-center gap-2">
                    {{ __('Desde') }}
                    <input v-model="form.from" type="date" name="from" class="field-input !w-auto !py-1.5">
                </label>
                <label class="flex items-center gap-2">
                    {{ __('Hasta') }}
                    <input v-model="form.to" type="date" name="to" class="field-input !w-auto !py-1.5">
                </label>
                <span class="ml-auto">{{ total }}</span>
            </div>
        </form>

        <div v-if="isEmpty" class="card flex flex-col items-center py-16 text-center">
            <span class="icon-tile h-14 w-14"><AdminIcon name="clipboard" class="h-7 w-7" /></span>
            <template v-if="hasFilters">
                <p class="mt-4 font-semibold text-slate-900">{{ __('No hay acciones con esos filtros.') }}</p>
                <Link :href="index.url()" class="mt-2 text-sm font-semibold text-emerald-700 hover:underline">{{ __('Quitar filtros') }}</Link>
            </template>
            <template v-else>
                <p class="mt-4 font-semibold text-slate-900">{{ __('Todavía no hay acciones registradas.') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('Aquí aparecerá cada cambio que se haga en el admin y cada inicio de sesión.') }}</p>
            </template>
        </div>
        <template v-else>
            <div class="space-y-6">
                <section v-for="day in days" :key="day.label">
                    <h2 class="mb-2 px-1 text-sm font-bold text-slate-500">{{ day.label }}</h2>

                    <ol class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                        <li v-for="log in day.logs" :key="log.id">
                            <div class="flex items-start gap-4 px-5 py-3.5">
                                <time class="w-12 shrink-0 pt-0.5 text-sm tabular-nums text-slate-400" :datetime="log.datetime" :title="log.fullTime">
                                    {{ log.time }}
                                </time>

                                <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-slate-100 text-xs font-bold text-slate-600" aria-hidden="true">
                                    {{ log.initial }}
                                </span>

                                <div class="min-w-0 flex-1">
                                    <p class="text-sm leading-6 text-slate-700">
                                        <span class="font-semibold text-slate-900">{{ log.userName }}</span>
                                        <span :class="['mx-1 inline-flex items-center rounded-full px-2 py-0.5 align-middle text-xs font-semibold ring-1', eventStyles[log.event] ?? 'bg-slate-100 text-slate-700 ring-slate-200']">{{ log.eventLabel }}</span>
                                        <template v-if="log.event === 'login_failed'">
                                            {{ __('como') }} <span class="font-semibold text-slate-900">{{ log.attempted }}</span>
                                        </template>
                                        <template v-else-if="!['login', 'logout'].includes(log.event)">
                                            <template v-if="log.module">
                                                <span class="text-slate-500">{{ log.module }}</span>
                                                <span v-if="log.hasLabel" class="text-slate-400">›</span>
                                            </template>
                                            <span class="font-semibold text-slate-900">{{ log.displayLabel }}</span>
                                        </template>
                                    </p>

                                    <p v-if="log.changedFields" class="mt-0.5 text-xs text-slate-500">
                                        {{ log.changedFields }}
                                    </p>
                                </div>

                                <div class="flex shrink-0 items-center gap-2">
                                    <span v-if="log.ip" class="hidden text-xs tabular-nums text-slate-400 md:inline" :title="log.userAgent ?? undefined">{{ log.ip }}</span>
                                    <button v-if="log.changes.length" type="button" class="btn-icon" :aria-expanded="open[log.id] ? 'true' : 'false'" :title="__('Ver detalle')" @click="open[log.id] = !open[log.id]">
                                        <span :class="['transition', open[log.id] && 'rotate-180']"><AdminIcon name="chevron-down" class="h-4 w-4" /></span>
                                        <span class="sr-only">{{ __('Ver detalle') }}</span>
                                    </button>
                                </div>
                            </div>

                            <div v-if="log.changes.length" v-show="open[log.id]" class="border-t border-slate-100 bg-slate-50/70 px-5 py-4 sm:pl-[6.5rem]">
                                <table class="w-full table-fixed text-left text-sm">
                                    <thead>
                                        <tr class="text-xs text-slate-500">
                                            <th class="w-1/4 pb-2 font-semibold">{{ __('Campo') }}</th>
                                            <th v-if="!onlyNew(log)" class="pb-2 font-semibold">{{ __('Antes') }}</th>
                                            <th v-if="log.event !== 'deleted'" class="pb-2 font-semibold">{{ onlyNew(log) ? __('Valor') : __('Después') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody class="align-top">
                                        <tr v-for="change in log.changes" :key="change.field" class="border-t border-slate-200/70">
                                            <td class="py-2 pr-3 font-medium text-slate-700">{{ change.field }}</td>
                                            <!-- Long texts: what changed in them, across the other columns. -->
                                            <td v-if="change.long" :colspan="onlyNew(log) || log.event === 'deleted' ? 1 : 2" class="py-2">
                                                <TextDiff :before="log.event === 'created' ? null : change.before" :after="log.event === 'deleted' ? null : change.after" :truncated="change.truncated" />
                                            </td>
                                            <template v-else>
                                            <td v-if="!onlyNew(log)" :class="['py-2 pr-3 break-words', log.event === 'updated' ? 'text-red-700/80 line-through decoration-red-300' : 'text-slate-700']">{{ change.before ?? '—' }}</td>
                                            <td v-if="log.event !== 'deleted'" :class="['py-2 break-words', log.event === 'updated' ? 'text-emerald-800' : 'text-slate-700']">{{ change.after ?? '—' }}</td>
                                            </template>
                                        </tr>
                                    </tbody>
                                </table>
                                <p v-if="log.userAgent" class="mt-3 truncate text-xs text-slate-400">{{ log.ip }} · {{ log.userAgent }}</p>
                            </div>
                        </li>
                    </ol>
                </section>
            </div>

            <div v-if="pagination" class="mt-6" @click="followPage" v-html="pagination"></div>
        </template>
    </AdminLayout>
</template>
