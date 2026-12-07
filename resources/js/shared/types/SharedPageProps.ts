import type { PageProps } from '@inertiajs/core';
import type { CurrentEntity } from '@/shared/types/models/CurrentEntity';

export interface SharedPageProps extends PageProps {
    flash: {
        error?: string,
        warning?: string,
        success?: string,
        info?: string,
    },
    /** The current tenant's entity; null outside a tenant. */
    entity?: CurrentEntity | null
};
