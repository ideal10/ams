import { usePage } from '@inertiajs/vue3';
import type { OrganizationPageProps } from '@/organization/types/OrganizationPageProps';

export function useIsEmbedded() {
    const page = usePage<OrganizationPageProps>();

    return page.props.isEmbedded;
}
