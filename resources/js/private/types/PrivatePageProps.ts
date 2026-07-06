import type { SharedPageProps } from '@/shared/types/SharedPageProps';
import type { PrivateUser } from '@/private/types/models/PrivateUser';

export interface PrivatePageProps extends SharedPageProps {
    isEmbedded: boolean,
    auth: {
        user: PrivateUser | null
    }
};
