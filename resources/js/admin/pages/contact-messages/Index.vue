<script setup lang="ts">
import { Link, router } from '@inertiajs/vue3';
import { reactive, ref } from 'vue';
import { destroy, index, show, toggleRead } from '@/actions/App/Http/Controllers/ContactMessageController';
import AdminIcon from '@/admin/components/AdminIcon.vue';
import DeleteModal from '@/admin/components/DeleteModal.vue';
import PageHeader from '@/admin/components/PageHeader.vue';
import AdminLayout from '@/admin/layouts/AdminLayout.vue';

/** One row, as ContactMessageController::index() sends it. */
interface MessageRow {
    id: number;
    name: string;
    organization: string;
    email: string;
    excerpt: string;
    date: string | null;
    read: boolean;
}

const props = defineProps<{
    messages: MessageRow[];
    total: string;
    unread: number;
    /** Laravel's pagination markup, or null on a single page. */
    pagination: string | null;
    filters: Partial<Record<'q' | 'status', string>>;
    hasFilters: boolean;
}>();

const deleteModal = ref<InstanceType<typeof DeleteModal> | null>(null);
const form = reactive({ q: props.filters.q ?? '', status: props.filters.status ?? '' });

function filter(): void {
    const query = Object.fromEntries(Object.entries(form).filter(([, value]) => value !== ''));
    router.get(index.url(), query);
}

const open = (message: MessageRow): void => router.visit(show.url(message.id));
const markToggled = (message: MessageRow): void => router.patch(toggleRead.url(message.id), {}, { preserveScroll: true });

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
            <PageHeader :title="__('Mensajes de contacto')" />
        </template>

        <form method="GET" :action="index.url()" class="card mb-6 !p-4" @submit.prevent="filter">
            <div class="grid grid-cols-1 gap-3 sm:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto]">
                <label class="relative block">
                    <span class="sr-only">{{ __('Buscar') }}</span>
                    <span class="pointer-events-none absolute inset-y-0 left-3.5 flex items-center text-slate-400">
                        <AdminIcon name="magnifying-glass" class="h-4 w-4" />
                    </span>
                    <input v-model="form.q" type="search" name="q" :placeholder="__('Buscar nombre, entidad o correo…')" class="field-input !py-2.5 pl-10">
                </label>

                <select v-model="form.status" name="status" class="field-input !py-2.5" :aria-label="__('Estado')">
                    <option value="">{{ __('Todos') }}</option>
                    <option value="unread">{{ __('Sin leer') }}</option>
                    <option value="read">{{ __('Leídos') }}</option>
                </select>

                <div class="flex items-center gap-2">
                    <button type="submit" class="btn-primary !px-5 !py-2.5 flex-1">{{ __('Filtrar') }}</button>
                    <Link v-if="hasFilters" :href="index.url()" class="btn-icon" :title="__('Quitar filtros')">
                        <AdminIcon name="x-mark" class="h-5 w-5" />
                        <span class="sr-only">{{ __('Quitar filtros') }}</span>
                    </Link>
                </div>
            </div>

            <p class="mt-3 text-right text-sm text-slate-500">
                {{ total }}<template v-if="unread"> · {{ __(':count sin leer', { count: unread }) }}</template>
            </p>
        </form>

        <div v-if="!messages.length" class="card flex flex-col items-center py-16 text-center">
            <span class="icon-tile h-14 w-14"><AdminIcon name="envelope" class="h-7 w-7" /></span>
            <template v-if="hasFilters">
                <p class="mt-4 font-semibold text-slate-900">{{ __('No hay mensajes con esos filtros.') }}</p>
                <Link :href="index.url()" class="mt-2 text-sm font-semibold text-emerald-700 hover:underline">{{ __('Quitar filtros') }}</Link>
            </template>
            <template v-else>
                <p class="mt-4 font-semibold text-slate-900">{{ __('Todavía no hay mensajes.') }}</p>
                <p class="mt-1 text-sm text-slate-500">{{ __('Aquí aparecerá cada mensaje que llegue desde el formulario de contacto de la página.') }}</p>
            </template>
        </div>
        <template v-else>
            <ol class="divide-y divide-slate-100 overflow-hidden rounded-2xl bg-white shadow-sm ring-1 ring-slate-100">
                <li v-for="message in messages" :key="message.id" :class="['flex cursor-pointer items-start gap-4 px-5 py-4 hover:bg-emerald-50/40', !message.read && 'bg-emerald-50/30']" @click="open(message)">
                    <span :class="['mt-2 h-2.5 w-2.5 shrink-0 rounded-full', message.read ? 'bg-transparent' : 'bg-emerald-500']" :title="message.read ? __('Leído') : __('Sin leer')"></span>

                    <div class="min-w-0 flex-1">
                        <p class="text-sm leading-6">
                            <Link :href="show.url(message.id)" :class="[message.read ? 'font-medium text-slate-700' : 'font-bold text-slate-900', 'hover:underline']">{{ message.name }}</Link>
                            <span class="text-slate-400"> · </span>
                            <span class="text-slate-600">{{ message.organization }}</span>
                        </p>
                        <p class="truncate text-xs text-slate-500">{{ message.email }}<template v-if="message.excerpt"> — {{ message.excerpt }}</template></p>
                    </div>

                    <div class="flex shrink-0 items-center gap-1">
                        <span class="mr-2 hidden text-xs tabular-nums text-slate-400 sm:inline">{{ message.date }}</span>
                        <button v-if="can('contact-messages.update')" type="button" class="btn-icon" :title="message.read ? __('Marcar como no leído') : __('Marcar como leído')" @click.stop="markToggled(message)">
                            <AdminIcon :name="message.read ? 'eye-slash' : 'check'" class="h-4 w-4" />
                            <span class="sr-only">{{ message.read ? __('Marcar como no leído') : __('Marcar como leído') }}</span>
                        </button>
                        <button v-if="can('contact-messages.delete')" type="button" class="btn-icon-delete" :title="__('Eliminar')" @click.stop="deleteModal?.open(destroy.url(message.id))">
                            <AdminIcon name="trash" class="h-4 w-4" />
                            <span class="sr-only">{{ __('Eliminar') }}</span>
                        </button>
                    </div>
                </li>
            </ol>

            <div v-if="pagination" class="mt-6" @click="followPage" v-html="pagination"></div>
        </template>

        <DeleteModal ref="deleteModal" :title="__('¿Eliminar este mensaje?')" />
    </AdminLayout>
</template>
