export type AgreementInstallmentDraft = {
    due_date: string | null;
    amount: number | null;
};

const toCents = (value: number | null | undefined): number => Math.round((value ?? 0) * 100);

/**
 * Whether the installments add up exactly to the agreement total. Compared in
 * integer cents so float noise (0.1 + 0.2) never blocks a valid schedule.
 */
export function installmentsMatchTotal(installments: Array<AgreementInstallmentDraft>, total: number): boolean {
    const installmentsCents = installments.reduce((sum, installment) => sum + toCents(installment.amount), 0);

    return installmentsCents === toCents(total);
}

function formatLocalDate(date: Date): string {
    const month = String(date.getMonth() + 1).padStart(2, '0');
    const day = String(date.getDate()).padStart(2, '0');

    return `${date.getFullYear()}-${month}-${day}`;
}

function addMonthsClamped(start: Date, months: number): Date {
    const target = new Date(start.getFullYear(), start.getMonth() + months, 1);
    const lastDayOfTarget = new Date(target.getFullYear(), target.getMonth() + 1, 0).getDate();
    target.setDate(Math.min(start.getDate(), lastDayOfTarget));

    return target;
}

/**
 * Splits the total into `count` monthly installments, the first due on
 * `start`. Every installment but the last is a whole-peso equal share and the
 * last one absorbs the remainder, same as the legacy "Asignar cuotas" helper.
 */
export function splitInstallments(total: number, count: number, start: Date = new Date()): Array<AgreementInstallmentDraft> {
    const totalCents = toCents(total);
    const installmentCount = Math.max(1, Math.floor(count));

    if (totalCents <= 0) {
        return [];
    }

    let shareCents = Math.round(totalCents / installmentCount / 100) * 100;

    // Tiny totals can round the shares so high the last one would be <= 0.
    if (installmentCount > 1 && shareCents * (installmentCount - 1) >= totalCents) {
        shareCents = Math.floor(totalCents / installmentCount);
    }

    return Array.from({ length: installmentCount }, (_, index) => {
        const isLast = index === installmentCount - 1;
        const amountCents = isLast ? totalCents - shareCents * (installmentCount - 1) : shareCents;

        return {
            due_date: formatLocalDate(addMonthsClamped(start, index)),
            amount: amountCents / 100,
        };
    });
}
