import type { Timestamps } from "@/shared/Types/Timestamps";
import type { SoftDeletes } from "@/shared/Types/SoftDeletes";

export type PropertyType = Timestamps & SoftDeletes & {
    id?: number;
    name: string;
    code: string;
};
