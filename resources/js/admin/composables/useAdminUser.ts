import { usePage } from '@inertiajs/vue3';
import type { AdminPageProps } from '@/admin/types/AdminPageProps';

export function useAdminUser() {
    const page = usePage<AdminPageProps>();

    return page.props.auth.user;
}
