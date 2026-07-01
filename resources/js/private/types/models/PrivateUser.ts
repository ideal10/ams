import type { Timestamps } from '@/shared/types/Timestamps';

export type PrivateUser = {
    id: number;
    name: string;
    username: string;
} & Timestamps;
