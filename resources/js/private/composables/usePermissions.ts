import { computed } from 'vue';
import { usePage } from '@inertiajs/vue3';
import type { PrivatePageProps } from '@/private/types/PrivatePageProps';

/**
 * Permission checks for hiding controls the server would refuse anyway.
 * Never use this as the only protection of an action.
 */
export function usePermissions() {
    const page = usePage<PrivatePageProps>();

    const granted = computed(() => new Set(page.props.auth.permissions ?? []));

    function can(permission: string): boolean {
        return granted.value.has(permission);
    }

    function canAny(permissions: string[]): boolean {
        return permissions.some(can);
    }

    return { can, canAny };
}
