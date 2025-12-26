import type { PageProps } from '@inertiajs/core';
import type { Tenant } from '@/shared/types/models/Tenant';

export interface SharedPageProps extends PageProps {
    flash: {
        error?: string,
        raw_error?: string,
        warning?: string,
        success?: string,
        info?: string,
    },
    tenant?: Tenant | null
};
