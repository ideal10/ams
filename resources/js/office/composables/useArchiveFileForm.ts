import { ref } from 'vue';
import type { ArchiveFileDetail, ArchiveFileForm, Person } from '@/office/types/documentManagement';

/** The form of a file: what it has, or an empty one that opens today. */
export function useArchiveFileForm(file: ArchiveFileDetail | null, today: string) {
    const form = ref<ArchiveFileForm>({
        series_id: file?.series_id ?? '',
        subject: file?.subject ?? '',
        party_identification: file?.party_identification ?? '',
        support: file?.support ?? 'physical',
        access_level: file?.access_level ?? 'public',
        access_reason: file?.access_reason ?? '',
        location_id: file?.location_id ?? '',
        folder: file?.folder ?? '',
        notes: file?.notes ?? '',
        opened_on: file?.opened_on ?? today,
    });
    const partyName = ref(file?.party_name ?? '');

    return {
        form,
        partyName,

        chooseParty(person: Person | null) {
            form.value.party_identification = person?.identification_number ?? '';
            partyName.value = person?.name ?? '';
        },

        /** What it still needs, as the message says it; '' when nothing. */
        missing(): string {
            const { series_id, subject, opened_on, access_level, access_reason } = form.value;
            const names = Object.entries({
                'la serie': series_id === '',
                'el asunto': subject.trim() === '',
                'la fecha de apertura': opened_on === '',
                'la norma o el motivo del acceso': access_level !== 'public' && access_reason.trim() === '',
            }).filter(([, isMissing]) => isMissing).map(([name]) => name);

            return names.length ? `Falta ${names.join(', ')}.` : '';
        },
    };
}
