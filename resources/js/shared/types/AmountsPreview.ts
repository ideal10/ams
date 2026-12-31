/** A fiscal year's amounts in whole pesos, as the server computes them for a document. */
export type YearSummary = {
    total_value: number;
    total_interest: number;
    total_incentive_discount: number;
    total_interest_discount: number;
    total: number;
};

/** What a document of the chosen years would charge. */
export type AmountsPreview = {
    years: number[];
    rows: Record<number, YearSummary>;
    total_interest: number;
    total_incentive_discount: number;
    total_interest_discount: number;
    administrative_charge: number;
    total: number;
};
