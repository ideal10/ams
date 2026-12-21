import type { SharedPageProps } from '@/shared/types/SharedPageProps';
import type { AdminUser } from '@/admin/types/models/AdminUser';

export interface AdminPageProps extends SharedPageProps {
    auth: {
        user: AdminUser | null
    },
    commandRunnerAvailable: boolean
};
