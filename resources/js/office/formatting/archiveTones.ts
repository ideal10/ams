import type { UiTone } from '@ideal10/stylebook';

/** The tone of a badge map of `archiveFiles` (`dm-badge--success` and so on); no tone is neutral. */
export function badgeTone(badge: string | undefined): UiTone {
    return (badge?.replace('dm-badge--', '') || 'neutral') as UiTone;
}
