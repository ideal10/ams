import { computed } from 'vue';
import { useForm } from '@inertiajs/vue3';
import { today } from '@/shared/formatting/dates';
import type { IcaPortalOption } from '@/counter/types/IcaTax';

/**
 * The Counter registration request form, shared by both designs.
 */
export function useIcaRegistrationForm(props: { identificationTypes: IcaPortalOption[]; regimes: IcaPortalOption[]; activities: { id: number }[]; roles: IcaPortalOption[] }, url: string) {
    const form = useForm({
        identification_number: '',
        party: {
            person_type: 'natural',
            identification_type: 'cc',
            business_name: '',
            first_name: '',
            first_surname: '',
            address: '',
            email: '',
            mobile_phone: '',
            department_code: '',
            municipality_code: '',
            tax_regime: '2',
        },
        commercial_name: '',
        regime: props.regimes[0]?.value ?? 'ordinary',
        registered_on: today(),
        establishment: { name: '', address: '', has_signs: false },
        activities: [props.activities[0]?.id ?? 0],
        role: props.roles[0]?.value ?? 'taxpayer',
    });

    const isLegal = computed(() => form.party.person_type === 'legal');
    const errors = computed(() => form.errors as Record<string, string | undefined>);

    function submit(): void {
        form.transform((data) => ({ ...data, establishment: { ...data.establishment, address: data.establishment.address || data.party.address } })).post(url);
    }

    return { form, isLegal, errors, submit };
}
