import type { Timestamps } from '@/shared/types/Timestamps';
import type { ActiveState } from '@/shared/types/ActiveState';

export type ICATaxRateSetting = {
    id?: number;
    type: string;
    type_label: string;
    value: number;
    applies_from_year: number;
    applies_to_year: number | null;
    legacy_concept_code: string | null;
} & Timestamps & ActiveState;
