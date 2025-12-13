import type { Timestamps } from "@/shared/types/Timestamps";

export type AdminUser = {
    id?: number;
    username: string;
    name: string;
} & Timestamps;

export type LoginForm = {
    username: string;
    password: string;
    remember: boolean;
};
