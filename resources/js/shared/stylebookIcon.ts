import { iconNames } from '@ideal10/stylebook';

/**
 * Icon names the server and the pages wrote for Bootstrap Icons (`bi-search`,
 * `slash-circle`), as the stylebook's icons (`UiIcon`) are named. A name that
 * is already the stylebook's goes through unchanged.
 */
const stylebookNames: Record<string, string> = {
    'arrow-repeat': 'refresh',
    'archive': 'folder',
    'bank': 'building',
    'bar-chart': 'chart',
    'box-arrow-up-right': 'external',
    'cash-coin': 'money',
    'cash-stack': 'money',
    'check-lg': 'check',
    'check2-circle': 'check',
    'check2-square': 'check',
    'clock-history': 'history',
    'exclamation-triangle': 'warning',
    'file-earmark': 'document',
    'file-earmark-pdf': 'pdf',
    'file-earmark-text': 'document',
    'file-earmark-word': 'document',
    'gear': 'settings',
    'house-door': 'home',
    'hourglass-split': 'hourglass',
    'journal-text': 'book',
    'list-task': 'tasks',
    'paperclip': 'attach',
    'pencil': 'edit',
    'people': 'users',
    'person': 'user',
    'plus-lg': 'add',
    'shield-lock': 'shield',
    'slash-circle': 'ban',
    'x-circle': 'close',
    'x-lg': 'close',
};

/**
 * @param fallback What to draw when the stylebook has no icon of that name
 *                 (nothing is drawn by default).
 */
export function stylebookIcon(name?: string | null, fallback = ''): string {
    if (!name) {
        return fallback;
    }

    const bare = name.replace(/^bi[\s-]+/, '').replace(/^bi-/, '');
    const mapped = stylebookNames[bare] ?? bare;

    return iconNames.includes(mapped) ? mapped : fallback || mapped;
}
