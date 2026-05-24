import type { SharedPageProps } from '@/shared/types/SharedPageProps';
import type { PublicUser } from '@/public/types/models/PublicUser';

export interface PublicPageProps extends SharedPageProps {
    auth: {
        user: PublicUser | null
    }
};
