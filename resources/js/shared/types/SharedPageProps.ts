import type { PageProps } from '@inertiajs/core';

export interface SharedPageProps extends PageProps {
    flash: {
        info?: string;
        success?: string;
        warning?: string;
    }
}
