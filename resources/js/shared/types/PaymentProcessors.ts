export type WompiPaymentProcessor = {
    public_key: string;
    private_key: string;
    events_secret: string;
    integrity_secret: string;
}

export type EcollectPaymentProcessor = {
    api_key: string;
    entity_code: string;
    service_code: string;
}

export type NuveiPaymentProcessor = {
    api_key: string;
    api_login: string;
}

export type PaymentProcessors = {
    wompi: WompiPaymentProcessor | null;
    ecollect: EcollectPaymentProcessor | null;
    nuvei: NuveiPaymentProcessor | null;
}

export const processorDefaults: {
    [K in keyof PaymentProcessors]-?: NonNullable<PaymentProcessors[K]>;
} = {
    wompi: {
        public_key: '',
        private_key: '',
        events_secret: '',
        integrity_secret: '',
    },
    ecollect: {
        api_key: '',
        entity_code: '',
        service_code: '',
    },
    nuvei: {
        api_key: '',
        api_login: '',
    },
};
