import type { FinancieroPostingAttempt } from '@/office/types/treasury/FinancieroPosting';

const OUTCOMES: Record<NonNullable<FinancieroPostingAttempt['outcome']>, string> = {
    posted: 'Contabilizado',
    failed: 'Fallido',
    skipped: 'Omitido',
};

export function attemptOutcome(outcome: FinancieroPostingAttempt['outcome']): string {
    return outcome === null ? 'En curso' : OUTCOMES[outcome];
}

/** What Financiero answered, in words: its message and the numbers of what it booked. */
export function describeAnswer(answer: Record<string, unknown> | null): string {
    if (answer === null) {
        return '—';
    }

    const parts = [
        answer.message,
        answer.tipo_comp && answer.numerotipo ? `Comprobante tipo ${answer.tipo_comp} Nro. ${answer.numerotipo}` : null,
        answer.manual_reference,
    ].filter((part) => typeof part === 'string' && part !== '');

    return parts.length ? parts.join(' — ') : 'Confirmado por Financiero';
}
