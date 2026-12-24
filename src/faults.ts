import type { Look } from './api';
import { lines, LONGEST } from './writing';

/** What is wrong, as a word of ours and what it names. */
export type Fault = [string, Record<string, string | number>?];
export type Faults = Partial<Record<keyof Look, Fault>>;

const size = (text: string) => [...text].length;
const long = (text: string, most: number): Fault | undefined => (size(text) > most ? ['fault.long', { most, now: size(text) }] : undefined);
const whole = (value: number | string): Fault | undefined => (/^\d{1,6}$/.test(String(value).trim()) ? undefined : ['fault.number']);

/** Nothing typed is cut or changed without a word: it stays, and the field says what is wrong. */
export function faults(look: Look): Faults {
    const tooLong = look.hover.findIndex((line) => size(line) > LONGEST.hover);
    const all: Faults = {
        list: lines(look.list ?? '') > 2 ? ['two_lines'] : long(look.list ?? '', LONGEST.list),
        join: lines(look.join ?? '') > 5 ? ['five_lines'] : long(look.join ?? '', LONGEST.join),
        version: long(look.version, LONGEST.version),
        online: whole(look.online),
        max: whole(look.max),
        hover: look.hover.length > LONGEST.hoverLines ? ['fault.hover_lines', { now: look.hover.length }] : tooLong >= 0 ? ['fault.hover_long', { line: tooLong + 1 }] : undefined,
    };
    return Object.fromEntries(Object.entries(all).filter(([, fault]) => fault));
}
