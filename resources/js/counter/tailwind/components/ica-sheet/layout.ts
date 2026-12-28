/**
 * The row order of the printed national ICA form (form 300), sections B to
 * E, with the printed hints and how each row is drawn. Labels and which
 * rows the taxpayer types come from the server (`FormLine`), so this file
 * only says where each line goes.
 */
export type IcaRowTone = 'plain' | 'deduction' | 'total' | 'strong' | 'discount';

export interface IcaRowDefinition {
    line: number;
    tone: IcaRowTone;
    /** Printed after the label, as on the paper form. */
    hint?: string;
}

export interface IcaSectionDefinition {
    key: string;
    title: string;
    rows: IcaRowDefinition[];
}

export const incomeSection: IcaSectionDefinition = {
    key: 'B',
    title: 'B. Base gravable',
    rows: [
        { line: 8, tone: 'total' },
        { line: 9, tone: 'deduction' },
        { line: 10, tone: 'total', hint: '(Renglón 8 menos 9)' },
        { line: 11, tone: 'deduction' },
        { line: 12, tone: 'deduction' },
        { line: 13, tone: 'deduction' },
        { line: 14, tone: 'deduction' },
        { line: 15, tone: 'deduction' },
        { line: 16, tone: 'total', hint: '(Renglón 10 menos 11, 12, 13, 14 y 15)' },
    ],
};

/** Rows 18 and 19 close section C; they are drawn there, not here. */
export const liquidationSection: IcaSectionDefinition = {
    key: 'D',
    title: 'D. Liquidación privada',
    rows: [
        { line: 20, tone: 'plain', hint: '(Renglón 17+19)' },
        { line: 21, tone: 'plain' },
        { line: 22, tone: 'plain' },
        { line: 23, tone: 'plain', hint: '(Si la hay, según el acuerdo municipal o distrital)' },
        { line: 24, tone: 'plain', hint: '(Si la hay, según el acuerdo municipal o distrital)' },
        { line: 25, tone: 'total', hint: '(Renglón 20+21+22+23+24)' },
        { line: 26, tone: 'deduction' },
        { line: 27, tone: 'deduction' },
        { line: 28, tone: 'deduction' },
        { line: 29, tone: 'deduction' },
        { line: 30, tone: 'plain', hint: '(Si existe, según el acuerdo municipal o distrital)' },
        { line: 31, tone: 'strong' },
        { line: 32, tone: 'deduction' },
        { line: 33, tone: 'total', hint: '(Renglón 25-26-27-28-29+30+31-32)' },
        { line: 34, tone: 'total', hint: '(Renglón 25-26-27-28-29+30+31-32) (Si el resultado es menor a cero)' },
    ],
};

export const paymentSection: IcaSectionDefinition = {
    key: 'E',
    title: 'E. Pago',
    rows: [
        { line: 35, tone: 'strong' },
        { line: 36, tone: 'discount', hint: '(Si existe, liquídelo según el acuerdo municipal o distrital)' },
        { line: 37, tone: 'strong' },
        { line: 38, tone: 'total', hint: '(Renglón 35-36+37)' },
    ],
};

/** Rows 39 and 40 sit under their own heading, "Sección pago voluntario". */
export const voluntaryRows: IcaRowDefinition[] = [
    { line: 39, tone: 'strong', hint: '(Según instrucciones del municipio/distrito)' },
    { line: 40, tone: 'total', hint: '(Renglón 38+39)' },
];

/** Most activity rows the form shows, and how many it starts with. */
export const MAX_ACTIVITY_ROWS = 25;
export const INITIAL_ACTIVITY_ROWS = 3;

/**
 * The cross-field rules the server enforces on the Counter form
 * (SaveCounterDeclarationRequest::after), mirrored here as hints. The
 * messages are the server's; the server stays authoritative.
 */
export const hintMessages = {
    outsideAboveTotal: 'El renglón 9 no puede ser mayor al renglón 8.',
    deductionsAboveIncome: 'Las deducciones no pueden ser mayores al renglón 10.',
    repeatedActivity: 'La actividad económica está repetida.',
} as const;

type Amounts = Record<string, string | null | undefined>;

const num = (amounts: Amounts, line: number): number => Number(amounts[String(line)] || 0);

/** Hints by line number for rows 9 and 16, from what the taxpayer typed. */
export function incomeHints(amounts: Amounts): Record<number, string | undefined> {
    if (num(amounts, 9) > num(amounts, 8)) {
        return { 9: hintMessages.outsideAboveTotal };
    }

    const deductions = [11, 12, 13, 14, 15].reduce((sum, line) => sum + num(amounts, line), 0);

    return deductions > num(amounts, 8) - num(amounts, 9) ? { 16: hintMessages.deductionsAboveIncome } : {};
}
