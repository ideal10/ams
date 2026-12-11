import { usePage } from '@inertiajs/vue3';
import type { App } from 'vue';
import type { AdminPageProps } from '@/admin/types/AdminPageProps';

export type Can = (permission: string) => boolean;

/**
 * can('services.create'): whether the signed-in user may do it, from the
 * permissions of their role (auth.can, shared by HandleInertiaRequests; ['*']
 * for the Super admin). Only hides buttons: the server checks again.
 */
export function check(granted: unknown, permission: string): boolean {
    return Array.isArray(granted) && (granted.includes('*') || granted.includes(permission));
}

/** can() for <script setup>. */
export function useCan(): Can {
    const page = usePage<AdminPageProps>();

    return (permission) => check(page.props.auth?.can, permission);
}

/** Installs `can()` in every template. */
export const can = {
    install(app: App): void {
        app.config.globalProperties.can = function (this: { $page?: { props?: Partial<AdminPageProps> } }, permission: string): boolean {
            return check(this.$page?.props?.auth?.can, permission);
        };
    },
};

declare module '@vue/runtime-core' {
    interface ComponentCustomProperties {
        can: Can;
    }
}
