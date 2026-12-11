import { usePage } from '@inertiajs/vue3';
import type { App } from 'vue';
import type { AdminPageProps } from '@/admin/types/AdminPageProps';

/** Values for the `:name` placeholders of a translated string. */
export type Replacements = Record<string, string | number | null | undefined>;

export type Translate = (key: string, replace?: Replacements) => string;

/**
 * Laravel-style __() for the Admin's Vue templates. The strings are the JSON
 * translations of the signed-in user's language (lang/{locale}.json), shared
 * by App\Http\Middleware\HandleInertiaRequests; a key without a translation
 * is shown as is, like Laravel does.
 *
 *   __('Hola, :name', { name: user.name })
 */
export function translate(translations: Record<string, string> | undefined, key: string, replace: Replacements = {}): string {
    let text = translations?.[key] ?? key;

    for (const [name, raw] of Object.entries(replace)) {
        const value = String(raw ?? '');

        text = text
            .replaceAll(`:${name.toUpperCase()}`, value.toUpperCase())
            .replaceAll(`:${name.charAt(0).toUpperCase()}${name.slice(1)}`, value.charAt(0).toUpperCase() + value.slice(1))
            .replaceAll(`:${name}`, value);
    }

    return text;
}

/** __() for <script setup>. */
export function useTrans(): Translate {
    const page = usePage<AdminPageProps>();

    return (key, replace) => translate(page.props.translations, key, replace);
}

/** Installs `__()` in every template. */
export const i18n = {
    install(app: App): void {
        app.config.globalProperties.__ = function (this: { $page?: { props?: Partial<AdminPageProps> } }, key: string, replace?: Replacements): string {
            return translate(this.$page?.props?.translations, key, replace);
        };
    },
};

declare module '@vue/runtime-core' {
    interface ComponentCustomProperties {
        __: Translate;
    }
}
