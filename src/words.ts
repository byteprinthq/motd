import { http, httpErrorToHuman, useExtensionTranslation } from '@pterodactyl/sdk';
import { useQuery } from '@tanstack/react-query';

type Say = (key: string, values?: Record<string, string | number>) => string;
type Words = { [key: string]: string | Words };

const GROUP = 'ext-motd::ui';

async function load(language: string): Promise<Words> {
    const { data } = await http.get<Record<string, Record<string, Words>>>('/locales/locale.json', { params: { locale: language, namespace: GROUP } });
    return data[language]?.[GROUP] ?? {};
}

function find(words: Words | undefined, key: string): string | undefined {
    const found = key.split('.').reduce<string | Words | undefined>((from, part) => (typeof from === 'object' ? from[part] : undefined), words);
    return typeof found === 'string' ? found : undefined;
}

/**
 * The words of resources/lang/<language>/ui.php. Text for people never stands in the code.
 *
 * For any language but English the panel asks its own route for two at once ("ar+en"), and that route refuses. Then people
 * would read the names of the words, so in that case each language is asked for by itself.
 */
export function useWords() {
    const { t: panel, locale, ready } = useExtensionTranslation('ui');
    // Without `ready`: until the panel has its words it gives back their names.
    const missing = panel('title') === 'title';
    const { data } = useQuery({
        queryKey: ['motd', 'words', locale],
        queryFn: () => Promise.all([...new Set([locale, locale.slice(0, 2).toLowerCase(), 'en'])].map((one) => (one === 'en' ? load(one) : load(one).catch(() => ({}) as Words)))),
        enabled: missing && ready,
        // Until they come nothing is said; the names of the words would help nobody.
        retry: true,
        retryDelay: (times) => Math.min(1000 * 2 ** times, 15_000),
        staleTime: Infinity,
        gcTime: Infinity,
    });
    const own: Say = (key, values = {}) => {
        if (!data) return '';
        const words = data.map((one) => find(one, key)).find((one) => one !== undefined) ?? key;
        return words.replace(/\{\{([\w.-]+)\}\}/g, (all, name: string) => String(values[name] ?? all));
    };
    const t: Say = missing ? own : panel;
    // What the extension refuses comes with a sentence in the person's language already. Anything else gets one of ours.
    const problem = (error: unknown) => {
        const status = (error as { response?: { status?: number } } | null)?.response?.status;
        if (status === undefined) return t('trouble.away');
        if (status === 403 && !(error as { response?: { data?: { errors?: { code?: string }[] } } }).response?.data?.errors?.[0]?.code?.match(/^[a-z_]+$/)) return t('trouble.right');
        return (status < 500 && status !== 404 && httpErrorToHuman(error).trim()) || t('trouble.other');
    };
    // The panel itself knows no direction, so the parts of this extension say their own.
    const dir = /^(ar|fa|he|ur)\b/i.test(locale) ? ('rtl' as const) : undefined;
    return { t, silent: missing && !data, locale, dir, problem };
}

/** "10 minutes" in every language, with the right ending. */
export const minutes = (count: number, locale: string) => new Intl.NumberFormat(locale, { style: 'unit', unit: 'minute', unitDisplay: 'long' }).format(count);
