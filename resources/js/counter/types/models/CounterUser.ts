import type { Timestamps } from "@/shared/types/Timestamps";

export type CounterUser = {
    id?: string;
    name: string;
    email: string;
    phone_number: string;
    address: string;
    identification_type: string | null;
    identification_number: string | null;
} & Timestamps;

export type RegisterForm = {
    username: string | null;
    name: string;
    email: string;
    phone_number: string | null;
    address: string | null;
    identification_type: string | null;
    identification_number: string | null;
    password: string;
    password_confirmation: string;
};

export type LoginForm = {
    email: string;
    password: string;
    remember: boolean;
};
