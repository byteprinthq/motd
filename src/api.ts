import { http } from '@pterodactyl/sdk';

export const STATES = ['off', 'starting', 'work', 'installing', 'suspended'] as const;
export type State = (typeof STATES)[number];
export const PARTS = ['texts', 'numbers', 'hover', 'version', 'icon', 'work', 'wake', 'sleep', 'real'] as const;
export type Part = (typeof PARTS)[number];
export const LANGUAGES = { en: 'English', ar: 'العربية', de: 'Deutsch', fr: 'Français', es: 'Español', ru: 'Русский', 'zh-Hans': '简体中文' } as const;

export interface Look {
    /** null: the default text. */
    list: string | null;
    /** The list text promises that joining starts the server, so it is only shown while that is so. */
    invites: boolean;
    join: string | null;
    version: string;
    /** What was typed, until it is saved. */
    online: number | string;
    max: number | string;
    hover: string[];
    icon: 'server' | 'own' | 'none';
}
export interface Text {
    list: string;
    join: string;
}
export interface Ready extends Text {
    invites: boolean;
}
/** Why joining does not start the server. The first three last until somebody changes something. */
export type Closed = 'nobody' | 'forbidden' | 'whitelist' | 'pause' | 'day' | 'busy' | 'silent' | 'plan';
export interface Work {
    on: boolean;
    reason: string;
    until: string | null;
}
export interface Wake {
    who: 'nobody' | 'whitelist' | 'everybody';
    say: string | null;
    sleep: boolean;
    minutes: number;
}
/** The node has no port for a server: what its owner does about it. */
export interface Setup {
    /** none set aside, or all taken */
    word: 'no_ports' | 'no_port';
    node: string;
    file: string;
    line: string;
    restart: string;
    /** the range that is there */
    now: string | null;
    /** where Node shows a command that does it, in Node's own words; null with an older Node, and when a range is there */
    page: { title: string; ports: string } | null;
}
export interface NodePorts {
    /** a word of Node when its program cannot be asked */
    why: string | null;
    used: number;
    all: number | null;
    now: string | null;
    setup: Setup | null;
}
export interface Page {
    wants: boolean;
    problem: string | null;
    setup: Setup | null;
    on: boolean;
    address: { host: string; node: string; port: number } | null;
    direct: { host: string; port: number } | null;
    now: State | 'running' | 'unknown';
    closed: Closed | null;
    /** It runs, and for some minutes the list has got no answer from it. */
    mute: boolean;
    zone: string;
    real: boolean;
    states: Record<State, Look>;
    texts: Record<State, { usual: Text; ready: Ready[] }>;
    pictures: Partial<Record<State | 'server', string>>;
    values: Record<'name' | 'next_start' | 'reason' | 'player', string>;
    lines: { list: string; join: string; hover: string };
    work: Work;
    wake: Wake & { usual: string };
    limits: { pause: number; daily: number; shortest: number; everybody: boolean; address: number };
    /** The server does not tell how many play. */
    silent: boolean;
    /** Of the server's owner: the texts that come along are in it. */
    language: string;
    may: Part[];
    /** What Plans gives this server. */
    plan: { wake: boolean; icon: boolean };
    can: { change: boolean; wake: boolean; stop: boolean };
    /** What the menu calls them, when they are there and open to this person. */
    others: { config: string | null; automation: string | null };
}
export interface Draft {
    zone: string;
    real: boolean;
    states: Record<State, Look>;
}

const at = (server: string, path = '') => `/api/client/servers/${server}/extensions/motd${path}`;
const put = async (server: string, path: string, body: unknown) => (await http.put<Page>(at(server, path), body)).data;

/** Can joining start the server at all, whatever is in the way for some minutes? */
export const wakes = ({ closed }: Page) => closed !== 'plan' && closed !== 'nobody' && closed !== 'forbidden' && closed !== 'whitelist';

export const api = {
    node: async (node: number) => (await http.get<NodePorts>(`/api/admin/extensions/motd/nodes/${node}`)).data,
    page: async (server: string) => (await http.get<Page>(at(server))).data,
    now: async (server: string) => (await http.get<Pick<Page, 'now' | 'closed' | 'mute'>>(at(server, '/now'))).data,
    ready: async (server: string, language: string) => (await http.get<{ ready: Record<State, Ready[]> }>(at(server, '/ready'), { params: { language } })).data.ready,
    turn: (server: string, on: boolean) => put(server, '/on', { on }),
    texts: (server: string, draft: Draft) => put(server, '/texts', draft),
    work: (server: string, work: Work) => put(server, '/work', work),
    wake: (server: string, wake: Wake) => put(server, '/wake', wake),
    picture: async (server: string, state: State | 'all', file: File) => {
        const form = new FormData();
        form.append('for', state);
        form.append('picture', file);
        return (await http.post<Page>(at(server, '/picture'), form)).data;
    },
};
