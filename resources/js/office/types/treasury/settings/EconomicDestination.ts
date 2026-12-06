import type { Timestamps } from '@/shared/types/Timestamps';
import type { ArchiveState } from '@/shared/types/ArchiveState';

export type EconomicDestination = {
    id?: number;
    name: string;
} & Timestamps & ArchiveState;
