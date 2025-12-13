import type { Timestamps } from "@/shared/types/Timestamps";

export type Domain = {
    id?: number;
    domain: string;
} & Timestamps;
