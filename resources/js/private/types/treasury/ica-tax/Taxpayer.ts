export type Taxpayer = {
    identification_number: string;
    document_type: string;
    name: string;
    address: string | null;
    phone: string | null;
    mobile_phone: string | null;
    email: string | null;
    department_code: string | null;
    municipality_code: string | null;
    tax_regime: string | null;
    is_taxpayer: boolean;
    is_active: boolean;
};
