import type { Timestamps } from "@/shared/types/Timestamps";
import type { SoftDeletes } from "@/shared/types/SoftDeletes";

export type ElectronicPaymentSetting = Timestamps & SoftDeletes & {
    id?: number;
    tenant_id: string | null;
    tenant?: { id: string; name: string } | null;
    type: string;
    is_active: boolean;
    test_mode: boolean;
    entity_code?: string;
    api_key?: string;
    service_code?: string;
    property_tax_service_code?: string | null;
    ica_service_code?: string | null;
    agreement_installment_service_code?: string | null;
    other_collections_service_code?: string | null;
    public_key?: string;
    private_key?: string;
    integrity_secret?: string;
    events_secret?: string;
    settings?: Record<string, unknown>;
};
