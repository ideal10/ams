import { usePage } from '@inertiajs/vue3';
import type { SharedPageProps } from '@/types/SharedPageProps';
import type { User } from '@/types/models/User';

export function useUser() {
    const page = usePage<SharedPageProps>();

    return page.props.auth.user as User;
}
