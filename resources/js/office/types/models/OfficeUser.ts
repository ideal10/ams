import type { Timestamps } from '@/shared/types/Timestamps';

export type OfficeUser = {
    id: number;
    name: string;
    username: string;
} & Timestamps;

export type LoginForm = {
    username: string;
    password: string;
    remember: boolean;
};
