import type { SharedPageProps } from '@/shared/types/SharedPageProps';
import type { OfficeUser } from '@/office/types/models/OfficeUser';
import type { Navigation, NavigationIndexEntry } from '@/office/types/Navigation';

export interface OfficePageProps extends SharedPageProps {
    isEmbedded: boolean,
    auth: {
        user: OfficeUser | null,
        /** Permission names the user holds. Hides controls only; the server enforces access. */
        permissions: string[],
        /** Names of the `*.create` routes the user may open (drives the action bar's "Nuevo" link). */
        creatableRoutes: string[],
    },
    navigation: Navigation,
    /** Every reachable link, for the shortcut search. */
    navigationIndex: NavigationIndexEntry[],
};
