import type { SharedPageProps } from '@/shared/types/SharedPageProps';
import type { AdminUser } from '@/admin/types/models/AdminUser';

export interface OrganizationPageProps extends SharedPageProps {
    isEmbedded: boolean,
    auth: {
        user: AdminUser | null
    }
};
