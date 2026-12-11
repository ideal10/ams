// Search over the icon library, for the Admin's icon picker
// (components/IconPicker.vue).

// Lucide's names and tags are English. resources/icons/es.json maps Spanish
// words to English terms so the admin can search in their own language; it
// is loaded with the library. Words not in it still match names and tags.

/** An icon the picker offers. */
export interface LibraryIcon {
    key: string;
    /** The SVG's inner markup. */
    svg: string;
    label: string;
    featured: boolean;
    /** Words of its key (and label, if featured), for ranking. */
    name: string[];
    /** Every searchable word. */
    words: string[];
}

/** Featured icons as key => { svg, label } (App\Site\Support\Icons::featured()). */
export type FeaturedIcons = Record<string, { svg: string; label: string }>;

/** resources/icons/lucide.json: key => [inner SVG, space-separated tags]. */
export type LucideData = Record<string, [string, string]>;

/** [Spanish word, English terms]. */
export type Dictionary = [string, string[]][];

const normalize = (text: string): string => text.toLowerCase().normalize('NFD').replace(/[̀-ͯ]/g, '').trim();

const humanize = (key: string): string => key.charAt(0).toUpperCase() + key.slice(1).replaceAll('-', ' ');
const LUCIDE_WRAPPER = (svg: string): string => `<g stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">${svg}</g>`;
const tokens = (text: string): string[] => normalize(text).split(/[\s-]+/).filter(Boolean);

// Words that carry no meaning in a search ("hoja de cálculo").
const STOPWORDS = new Set(['de', 'del', 'la', 'el', 'los', 'las', 'un', 'una', 'y', 'o', 'en', 'con', 'para', 'por', 'al', 'a']);

/** Spanish dictionary (resources/icons/es.json) as [word, englishTerms[]]. */
export function buildDictionary(es: Record<string, string>): Dictionary {
    return Object.entries(es)
        .filter(([word]) => !word.startsWith('_'))
        .map(([word, terms]) => [word, terms.split(' ')]);
}

/**
 * Featured icons first, with their Spanish labels and the SVG the Site draws
 * for them; then the rest of Lucide, alphabetically.
 */
export function buildLibrary(data: LucideData, featured: FeaturedIcons): LibraryIcon[] {
    const first = Object.entries(featured).map(([key, { svg, label }]) => ({
        key,
        svg,
        label,
        featured: true,
        name: tokens(`${label} ${key}`),
        words: tokens(`${label} ${key} ${data[key]?.[1] ?? ''}`),
    }));
    const rest = Object.entries(data)
        .filter(([key]) => !(key in featured))
        .map(([key, [svg, tags]]) => ({
            key,
            svg: LUCIDE_WRAPPER(svg),
            label: humanize(key),
            featured: false,
            name: tokens(key),
            words: tokens(`${key} ${tags}`),
        }));

    return [...first, ...rest];
}

/**
 * English terms for a Spanish word. Matches while typing ("cami" → camión)
 * and plurals ("camiones" → camión, "carpetas" → carpeta).
 */
function translate(dictionary: Dictionary, word: string): string[] {
    const terms: string[] = [];

    for (const [es, en] of dictionary) {
        const first = es.split(' ')[0] ?? es;

        if (es === word || (word.length >= 3 && first.startsWith(word)) || (first.length >= 4 && word.startsWith(first))) {
            terms.push(...en);
        }
    }

    return terms;
}

/**
 * Icons matching every word of `query`, by the word itself or one of its
 * English terms, compared with the start of each name/tag word ("lock" finds
 * "lock" and "locked", not "clock"). Icons whose name matches come first.
 */
export function searchIcons(library: LibraryIcon[], dictionary: Dictionary, query: string): LibraryIcon[] {
    const words = tokens(query).filter((w) => !STOPWORDS.has(w));

    if (!words.length) {
        return library;
    }

    const groups = words.map((w) => [w, ...translate(dictionary, w)]);
    const hits = (list: string[], group: string[]): boolean => group.some((term) => list.some((word) => word.startsWith(term)));

    return library
        .filter((icon) => groups.every((group) => hits(icon.words, group)))
        // Rank by how many search terms the icon's own name contains, so
        // "lluvia" (cloud, rain) puts cloud-rain before cloud-backup.
        .map((icon, index) => ({
            icon,
            index,
            score: groups.reduce((sum, group) => sum + [...new Set(group)].filter((term) => icon.name.some((w) => w.startsWith(term))).length, 0),
        }))
        .sort((a, b) => b.score - a.score || a.index - b.index)
        .map(({ icon }) => icon);
}
