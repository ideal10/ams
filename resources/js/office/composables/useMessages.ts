import { reactive, readonly } from 'vue';

/**
 * The questions and answers the document management screens show over the
 * page, one at a time, drawn by `DmMessages.vue` in their layout.
 */
export interface Message {
    kind: 'success' | 'error' | 'warning';
    title: string;
    text: string;
    confirmLabel: string;
    /** Empty for a message that is only read. */
    cancelLabel: string;
    input: { type: 'text' | 'date'; label: string; value: string; maxlength: number; missing: string } | null;
}

type Answer = string | boolean;

const state = reactive<{ current: Message | null }>({ current: null });
let answer: ((value: Answer) => void) | null = null;

function show(message: Partial<Message> & Pick<Message, 'kind' | 'title'>): Promise<Answer> {
    answer?.(false);
    state.current = { text: '', confirmLabel: 'Continuar', cancelLabel: '', input: null, ...message };

    return new Promise((resolve) => {
        answer = resolve;
    });
}

export function useMessages() {
    return {
        state: readonly(state),

        /** The person's answer: false when cancelled, the text or true otherwise. */
        respond(value: Answer) {
            const resolve = answer;
            answer = null;
            state.current = null;
            resolve?.(value);
        },

        alert: (text: string) => show({ kind: 'error', title: 'Error!', text }),

        async success(text: string, title = 'Listo') {
            await show({ kind: 'success', title, text });
        },

        async confirm(title: string, text = ''): Promise<boolean> {
            return (await show({ kind: 'warning', title, text, confirmLabel: 'Sí', cancelLabel: 'No, cancelar' })) !== false;
        },

        /** Asks for a text or a date; null when cancelled. */
        async ask(title: string, label: string, options: { type?: 'text' | 'date'; value?: string; text?: string; button?: string; maxlength?: number; missing?: string } = {}): Promise<string | null> {
            const { type = 'text', value = '', text = '', button = 'Continuar', maxlength = 300, missing = type === 'date' ? 'Escriba la fecha.' : 'Escriba el motivo.' } = options;
            const result = await show({ kind: 'warning', title, text, confirmLabel: button, cancelLabel: 'Cancelar', input: { type, label, value, maxlength, missing } });

            return typeof result === 'string' ? result : null;
        },
    };
}
