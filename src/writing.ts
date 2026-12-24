/** Texts as people write them. php/Writing.php does the same for the game; tests/writing.json keeps the two together. */
export const COLOURS: [string, string][] = [
    ['0', '#000000'], ['1', '#0000aa'], ['2', '#00aa00'], ['3', '#00aaaa'], ['4', '#aa0000'], ['5', '#aa00aa'], ['6', '#ffaa00'], ['7', '#aaaaaa'],
    ['8', '#555555'], ['9', '#5555ff'], ['a', '#55ff55'], ['b', '#55ffff'], ['c', '#ff5555'], ['d', '#ff55ff'], ['e', '#ffff55'], ['f', '#ffffff'],
];
export const STYLES = ['l', 'o', 'n', 'm', 'k', 'r'] as const;
export const VALUES = ['name', 'next_start', 'reason', 'player'] as const;
export type Values = Partial<Record<string, string>>;

export interface Piece {
    text: string;
    colour?: string;
    bold?: boolean;
    italic?: boolean;
    under?: boolean;
    strike?: boolean;
    odd?: boolean;
}

export const LOOKS = { l: 'bold', o: 'italic', n: 'under', m: 'strike', k: 'odd' } as const;
const CODE = /(§(?:#[0-9a-f]{6}|[0-9a-fk-or]))/iu;
const known = (name: string) => (VALUES as readonly string[]).includes(name);

export const plain = (text: string) => text.replace(/§(#[0-9a-f]{6}|[0-9a-fk-or])/giu, '').replace(/§/g, '');

export function fill(text: string, values: Values): string {
    return text
        .replace(/\[\[(.*?)\]\]/gsu, (_, part: string) => ([...part.matchAll(/\{(\w+)\}/g)].some(([, name]) => known(name!) && !values[name!]) ? '' : part))
        .replace(/\{(\w+)\}/g, (all, name: string) => (known(name) ? plain(values[name] ?? '') : all));
}

export function pieces(text: string): Piece[] {
    const all: Piece[] = [];
    let look: Omit<Piece, 'text'> = {};
    for (const part of text.split(CODE)) {
        const code = /^§(#[0-9a-f]{6}|[0-9a-fk-or])$/iu.exec(part)?.[1]?.toLowerCase();
        if (code === undefined) {
            if (part) all.push({ ...look, text: part });
        } else if (code === 'r') look = {};
        else if (code in LOOKS) look = { ...look, [LOOKS[code as keyof typeof LOOKS]]: true };
        else look = { colour: COLOURS.find(([one]) => one === code)?.[1] ?? code };
    }
    return all;
}

/** Pieces by line. A colour goes on into the next line, as in the game. */
export function rows(text: string, most: number): Piece[][] {
    const all: Piece[][] = [[]];
    for (const piece of pieces(text)) {
        piece.text.split('\n').forEach((part, n) => {
            if (n > 0) all.push([]);
            if (part) all.at(-1)!.push({ ...piece, text: part });
        });
    }
    return all.slice(0, most);
}

export const lines = (text: string) => text.split('\n').length;
/** About so many letters fit beside the picture; the game knows only pixels. */
export const isLong = (text: string) => plain(text).split('\n').some((line) => [...line].length > 45);

/** One letter and how it looks. The coloured field works with these, so nobody sees a code there. */
export interface Letter {
    sign: string;
    look: Omit<Piece, 'text'>;
}
const CODES = { bold: 'l', italic: 'o', under: 'n', strike: 'm', odd: 'k' } as const;

export const letters = (text: string): Letter[] => pieces(text).flatMap(({ text: part, ...look }) => [...part].map((sign) => ({ sign, look })));
const same = (one: Letter['look'], other: Letter['look']) => one.colour === other.colour && (Object.keys(CODES) as (keyof typeof CODES)[]).every((key) => !one[key] === !other[key]);

/** Back to codes, with no more of them than needed. */
export function written(all: Letter[]): string {
    let now: Letter['look'] = {};
    let text = '';
    for (const { sign, look } of all) {
        // A space or a new line shows no colour; nothing changes for it unless a line goes through or under it.
        const shows = sign !== '\n' && !(sign === ' ' && !look.under && !look.strike && !now.under && !now.strike);
        if (shows && !same(now, look)) {
            const more = (Object.keys(CODES) as (keyof typeof CODES)[]).filter((key) => look[key]);
            const adds = now.colour === look.colour && more.length > 0 && (Object.keys(CODES) as (keyof typeof CODES)[]).every((key) => !now[key] || look[key]);
            if (adds) text += more.filter((key) => !now[key]).map((key) => `§${CODES[key]}`).join('');
            else text += (look.colour ? `§${COLOURS.find(([, colour]) => colour === look.colour)?.[0] ?? look.colour}` : '§r') + more.map((key) => `§${CODES[key]}`).join('');
            now = look;
        }
        text += sign;
    }
    return text;
}

/** What somebody typed, found by comparing: the new letters look like the one before them. */
export function typed(old: Letter[], text: string, look?: Letter['look']): Letter[] {
    const now = [...text];
    let from = 0;
    while (from < old.length && from < now.length && old[from]!.sign === now[from]) from++;
    let end = 0;
    while (end < old.length - from && end < now.length - from && old[old.length - 1 - end]!.sign === now[now.length - 1 - end]) end++;
    const like = look ?? old[from - 1]?.look ?? old[from]?.look ?? {};
    return [...old.slice(0, from), ...now.slice(from, now.length - end).map((sign) => ({ sign, look: like })), ...old.slice(old.length - end)];
}

/** The same text with the same codes, so that two can be compared. */
export const tidy = (text: string) => written(letters(text));

export const LONGEST = { list: 300, join: 600, version: 60, hover: 100, hoverLines: 10, reason: 80 } as const;
