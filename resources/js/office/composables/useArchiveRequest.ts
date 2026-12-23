import axios from 'axios';
import { ref } from 'vue';
import { useMessages } from '@/office/composables/useMessages';

/** How many requests are under way, for the "IDEAL 10" loading of the layout. */
export const pendingRequests = ref(0);

export interface RequestFailure {
    message: string;
    errors: string[];
}

/** What a write answers. */
export interface Written {
    message: string;
    /** What the record is called by, as its address has it. */
    id?: string | number;
}

type Payload = Record<string, unknown>;

function toFormData(data: Payload, form = new FormData(), prefix = ''): FormData {
    Object.entries(data).forEach(([key, value]) => {
        const name = prefix ? `${prefix}[${key}]` : key;

        if (value instanceof File) {
            form.append(name, value);
        } else if (Array.isArray(value)) {
            value.forEach((item, index) => toFormData({ [String(index)]: item }, form, name));
        } else if (value !== null && typeof value === 'object') {
            toFormData(value as Payload, form, name);
        } else if (value !== undefined && value !== null) {
            form.append(name, typeof value === 'boolean' ? (value ? '1' : '0') : String(value));
        }
    });

    return form;
}

function hasFile(value: unknown): boolean {
    return value instanceof File || (value !== null && typeof value === 'object' && Object.values(value).some(hasFile));
}

function failure(error: unknown): RequestFailure {
    const data = axios.isAxiosError(error) ? error.response?.data : null;
    const errors = data?.errors ? (Object.values(data.errors) as string[][]).flat() : [];

    if (axios.isAxiosError(error) && error.response) {
        if (error.response.status === 419 || error.response.status === 401) {
            return { message: 'La sesión terminó. Vuelva a ingresar.', errors: [] };
        }
        if (error.response.status === 413) {
            return { message: 'Los archivos pesan más de lo que recibe el servidor.', errors: [] };
        }
        if (error.response.status === 403) {
            return { message: 'No tiene permiso para hacerlo.', errors: [] };
        }

        return { message: data?.error ?? errors[0] ?? 'No se pudo completar. Intente de nuevo.', errors: data?.lines ?? [] };
    }

    return { message: 'No se pudo comunicar con el servidor.', errors: [] };
}

/**
 * Writes and look-ups of the document management screens. The server answers
 * JSON: what was done, or why it was refused, which is shown as it says it.
 */
export function useArchiveRequest() {
    const messages = useMessages();
    const busy = ref(false);

    async function run<T>(request: () => Promise<{ data: T }>, onFailure?: (failure: RequestFailure) => void, isQuiet = false): Promise<T | null> {
        busy.value = true;
        pendingRequests.value += isQuiet ? 0 : 1;
        let failed: RequestFailure;
        try {
            return (await request()).data;
        } catch (error) {
            failed = failure(error);
        } finally {
            busy.value = false;
            pendingRequests.value -= isQuiet ? 0 : 1;
        }
        if (onFailure) {
            onFailure(failed);
        } else {
            messages.alert([failed.message, ...failed.errors].join('\n'));
        }

        return null;
    }

    return {
        busy,

        /** A quiet one, as while typing, does not cover the page with the loading. */
        get: <T>(url: string, params: Payload = {}, isQuiet = false) => run<T>(() => axios.get<T>(url, { params, headers: { Accept: 'application/json' } }), undefined, isQuiet),

        /** Sends as JSON, or as a form when files go along: PHP drops what a form has over a thousand fields. */
        send: <T = Written>(route: { url: string; method: string }, data: Payload = {}, onFailure?: (failure: RequestFailure) => void) =>
            run<T>(() => (hasFile(data)
                ? axios.post<T>(route.url, toFormData(route.method === 'post' ? data : { ...data, _method: route.method }), { headers: { Accept: 'application/json' } })
                : axios.request<T>({ url: route.url, method: route.method, data, headers: { Accept: 'application/json' } })), onFailure),
    };
}
