/** An outstanding fiscal year as the settlement create pages list it. */
export type OutstandingYear = {
    fiscal_year: number;
    total_value: string;
    total_interest: string;
    total: string;
    /** Meets Estatuto Tributario art. 817's five-year term. */
    prescribed: boolean;
    /** One of the years these amounts were computed together for. */
    chosen: boolean;
};
