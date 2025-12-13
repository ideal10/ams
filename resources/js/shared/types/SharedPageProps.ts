import type { PageProps } from '@inertiajs/core';
import type { Tenant } from '@/shared/types/models/Tenant';

export interface SharedPageProps extends PageProps {
    flash: {
        info?: string,
        success?: string,
        warning?: string,
        error?: string,
    },
    tenant?: Tenant | null
};
