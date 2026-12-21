import { computed, ref, watch } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { preview, store, update } from '@/actions/App/Counter/Http/Controllers/Page/IcaTax/IcaTaxPortalDeclarationController';
import type { IcaPortalFormProps, IcaPortalLine } from '@/counter/types/IcaTax';

/**
 * The guided ICA form on the Counter, shared by both designs: its fields,
 * the live totals AMS works out as the taxpayer types, and saving the draft.
 */
export function useIcaDeclarationForm(props: IcaPortalFormProps) {
    const draft = props.declaration;

    const form = useForm({
        form_type: draft?.form_type ?? props.formTypes[0]?.value ?? 'annual',
        fiscal_year: draft?.fiscal_year ?? props.maxYear - 1,
        period: draft?.period ?? null as number | null,
        activity_type: draft?.activity_type ?? props.activityTypes[0]?.value ?? 'commercial',
        calculation_mode: 'automatic',
        installments: draft?.installments ?? 1,
        amounts: { ...(draft?.amounts ?? {}) } as Record<string, string>,
        activities: (draft?.activities ?? [{ economic_activity_id: props.activities[0]?.id ?? 0, income: '' }]).map((row) => ({ ...row })),
        withholdings: (draft?.withholdings ?? []).map((row) => ({ ...row })),
    });

    const isWithholding = computed(() => props.formTypes.find((type) => type.value === form.form_type)?.is_withholding ?? false);
    const totals = ref<{ lines: IcaPortalLine[]; total: string } | null>(null);
    const previewError = ref<string | null>(null);

    function payload() {
        const data = { ...form.data() } as Record<string, unknown>;

        if (draft) {
            delete data.form_type;
            delete data.fiscal_year;
        }

        if (isWithholding.value) {
            data.activities = [];
            data.amounts = {};
        } else {
            data.withholdings = [];
        }

        data.amounts = Object.fromEntries(Object.entries(data.amounts as Record<string, string>).filter(([, value]) => value !== '' && value !== null));

        return data;
    }

    let timer: ReturnType<typeof setTimeout> | undefined;

    function refresh(): void {
        if (draft) {
            return;
        }

        clearTimeout(timer);
        timer = setTimeout(async () => {
            // Laravel sets XSRF-TOKEN as a readable cookie for exactly this header.
            const xsrf = decodeURIComponent(document.cookie.split('; ').find((cookie) => cookie.startsWith('XSRF-TOKEN='))?.slice(11) ?? '');
            const response = await fetch(preview.url(props.taxpayer.id), {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', 'X-XSRF-TOKEN': xsrf, 'X-Requested-With': 'XMLHttpRequest', Accept: 'application/json' },
                body: JSON.stringify(payload()),
            });

            if (!response.ok) {
                previewError.value = response.status === 429 ? 'Espere un momento antes de volver a calcular.' : 'Complete los datos para ver el total.';

                return;
            }

            totals.value = await response.json();
            previewError.value = null;
        }, 600);
    }

    watch(() => form.data(), refresh, { deep: true, immediate: true });

    function addActivity(): void {
        form.activities.push({ economic_activity_id: props.activities[0]?.id ?? 0, income: '' });
    }

    function addWithholding(): void {
        form.withholdings.push({ identification: '', name: '', amount: '' });
    }

    function submit(): void {
        form.transform(() => payload());

        if (draft) {
            form.put(update.url(draft.id));
        } else {
            form.post(store.url(props.taxpayer.id));
        }
    }

    return { form, isWithholding, totals, previewError, addActivity, addWithholding, submit };
}
