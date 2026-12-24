import { useEffect, useImperativeHandle, useLayoutEffect, useRef, type Ref } from 'react';
import { letters, typed, written, type Letter } from './writing';

export interface FieldHandle {
    /** A colour or style for what is marked, or for what is typed next. null: plain again. */
    look: (part: Letter['look'] | null) => void;
    insert: (text: string) => void;
}
interface Props {
    id: string;
    label: string;
    value: string;
    rows: number;
    disabled: boolean;
    wrong: boolean;
    handle: Ref<FieldHandle>;
    change: (value: string) => void;
}

const isEnd = (node: Node) => node instanceof HTMLElement && node.dataset.end !== undefined;

/** The text in the element, with a new line for every break the browser may have made. */
function read(node: Node): string {
    if (node.nodeType === Node.TEXT_NODE) return node.nodeValue ?? '';
    if (isEnd(node)) return '';
    if (node.nodeName === 'BR') return '\n';
    return [...node.childNodes].map(read).join('');
}

/** What somebody wrote. The browser puts a break of its own where nothing is left on the last line; that one is no new line. */
function wrote(root: HTMLElement): string {
    const text = read(root);
    const end = root.lastChild;
    const last = end?.nodeName === 'BR' ? end : end?.lastChild;
    return last?.nodeName === 'BR' && !isEnd(last) && (root.textContent === '' || text.endsWith('\n\n')) ? text.slice(0, -1) : text;
}

/** How many signs stand before a place in the element. */
function before(root: HTMLElement, node: Node, offset: number): number {
    const range = document.createRange();
    range.selectNodeContents(root);
    range.setEnd(node, offset);
    return [...read(range.cloneContents())].length;
}

function place(root: HTMLElement, at: number): [Node, number] {
    let left = at;
    for (const piece of root.childNodes) {
        const text = piece.firstChild;
        if (!(text instanceof Text)) continue;
        const signs = [...text.data];
        if (left <= signs.length) return [text, signs.slice(0, left).join('').length];
        left -= signs.length;
    }
    return [root, root.childNodes.length];
}

/**
 * A field in which the text has its colours. The browser changes the text, we find out what changed and draw it anew; so
 * every keyboard works, also those that put letters together.
 */
export function Field({ id, label, value, rows, disabled, wrong, handle, change }: Props) {
    const box = useRef<HTMLDivElement>(null);
    const now = useRef<Letter[]>(letters(value));
    const next = useRef<Letter['look'] | undefined>(undefined);
    const busy = useRef(false);
    const caret = useRef<[number, number] | null>(null);
    const last = useRef<[number, number]>([Infinity, Infinity]);
    const past = useRef<{ back: string[]; again: string[] }>({ back: [], again: [] });

    const marked = (): [number, number] => {
        const root = box.current!;
        const range = document.getSelection()?.rangeCount ? document.getSelection()!.getRangeAt(0) : null;
        if (!range || !root.contains(range.startContainer) || !root.contains(range.endContainer)) return last.current;
        return [before(root, range.startContainer, range.startOffset), before(root, range.endContainer, range.endOffset)];
    };
    const draw = () => {
        const root = box.current!;
        const groups: Letter[][] = [];
        for (const one of now.current) (groups.at(-1)?.[0]?.look === one.look ? groups.at(-1)! : (groups.push([]), groups.at(-1)!)).push(one);
        root.replaceChildren(
            ...groups.map((group) => {
                const piece = document.createElement('span');
                const { colour, bold, italic, under, strike, odd } = group[0]!.look;
                piece.textContent = group.map((one) => one.sign).join('');
                if (colour) piece.style.color = colour;
                if (bold) piece.style.fontWeight = '700';
                if (italic) piece.style.fontStyle = 'italic';
                if (under || strike) piece.style.textDecoration = [under && 'underline', strike && 'line-through'].filter(Boolean).join(' ');
                if (odd) piece.dataset.odd = '';
                return piece;
            }),
        );
        // Without something behind it a new line at the end cannot be seen.
        if (now.current.at(-1)?.sign === '\n') root.append(Object.assign(document.createElement('br'), { className: 'motdx-end' }));
        root.querySelector<HTMLElement>('.motdx-end')?.setAttribute('data-end', '');
        if (caret.current && document.activeElement === root) {
            const [from, to] = caret.current.map((at) => place(root, at)) as [[Node, number], [Node, number]];
            document.getSelection()?.setBaseAndExtent(...from, ...to);
        }
        caret.current = null;
    };
    const set = (all: Letter[], from: number, to = from, keep = true) => {
        const text = written(all);
        if (keep && text !== written(now.current)) {
            past.current.back.push(written(now.current));
            past.current.back = past.current.back.slice(-100);
            past.current.again = [];
        }
        now.current = all;
        caret.current = last.current = [from, to];
        draw();
        change(text);
    };
    const insert = (text: string) => {
        const [from, to] = marked().map((at) => Math.min(at, now.current.length)) as [number, number];
        const look = next.current ?? now.current[from - 1]?.look ?? now.current[from]?.look ?? {};
        box.current!.focus();
        set([...now.current.slice(0, from), ...[...text].map((sign) => ({ sign, look })), ...now.current.slice(to)], from + [...text].length);
    };
    const back = (from: 'back' | 'again', to: 'back' | 'again') => {
        const text = past.current[from].pop();
        if (text === undefined) return;
        past.current[to].push(written(now.current));
        const all = letters(text);
        set(all, all.length, all.length, false);
    };
    const actions = useRef({ insert, back });
    actions.current = { insert, back };

    useImperativeHandle(handle, () => ({
        insert: (text) => actions.current.insert(text),
        look: (part) => {
            const [from, to] = marked().map((at) => Math.min(at, now.current.length)) as [number, number];
            // A colour ends bold and the like, as in the game; a style comes on top, and pressed again it goes.
            const mix = (old: Letter['look'], off: boolean): Letter['look'] => (part === null ? {} : part.colour ? { ...old, ...part } : off ? Object.fromEntries(Object.entries(old).filter(([key]) => !(key in part))) : { ...old, ...part });
            box.current!.focus();
            if (from === to) {
                const old = next.current ?? now.current[from - 1]?.look ?? {};
                next.current = mix(old, part !== null && Object.keys(part).every((key) => key in old));
                caret.current = [from, to];
                draw();
                return;
            }
            const some = now.current.slice(from, to);
            const off = part !== null && !part.colour && some.every((one) => Object.keys(part).every((key) => key in one.look));
            const made = new Map<Letter['look'], Letter['look']>();
            const turned = some.map((one) => ({ ...one, look: made.get(one.look) ?? made.set(one.look, mix(one.look, off)).get(one.look)! }));
            set([...now.current.slice(0, from), ...turned, ...now.current.slice(to)], from, to);
        },
    }));

    useLayoutEffect(() => {
        // Changed from outside: a ready text, the codes, another state.
        if (written(now.current) !== written(letters(value))) {
            now.current = letters(value);
            next.current = undefined;
            past.current = { back: [], again: [] };
            last.current = [Infinity, Infinity];
        }
        if (!busy.current) {
            if (document.activeElement === box.current) caret.current ??= marked();
            draw();
        }
    }, [value]);

    useEffect(() => {
        const root = box.current!;
        // The browser's own events: React knows no "beforeinput" of this kind.
        const first = (event: InputEvent) => {
            if (event.inputType === 'insertParagraph' || event.inputType === 'insertLineBreak') {
                event.preventDefault();
                actions.current.insert('\n');
            } else if (event.inputType === 'historyUndo' || event.inputType === 'historyRedo') {
                event.preventDefault();
                event.inputType === 'historyUndo' ? actions.current.back('back', 'again') : actions.current.back('again', 'back');
            } else if (event.inputType === 'insertFromPaste' || event.inputType === 'insertFromDrop') {
                const text = event.dataTransfer?.getData('text/plain') ?? event.data;
                if (text === null || event.inputType === 'insertFromDrop') return;
                event.preventDefault();
                actions.current.insert(text.replace(/\r/g, '').replace(/§(#[0-9a-f]{6}|[0-9a-fk-or])/giu, ''));
            }
        };
        const moved = () => {
            if (document.activeElement !== root || busy.current) return;
            const at = marked();
            if (at[0] !== last.current[0] || at[1] !== last.current[1]) next.current = undefined;
            last.current = at;
        };
        root.addEventListener('beforeinput', first);
        document.addEventListener('selectionchange', moved);
        return () => {
            root.removeEventListener('beforeinput', first);
            document.removeEventListener('selectionchange', moved);
        };
    }, []);

    const take = () => {
        if (busy.current) return;
        const [from] = marked();
        set(typed(now.current, wrote(box.current!), next.current), from);
    };

    return (
        <div
            ref={box}
            id={id}
            className='motdx-field-text'
            role='textbox'
            aria-multiline
            aria-label={label}
            aria-describedby={`${id}-help`}
            aria-invalid={wrong}
            aria-disabled={disabled || undefined}
            tabIndex={0}
            dir='ltr'
            spellCheck={false}
            contentEditable={!disabled}
            suppressContentEditableWarning
            style={{ minBlockSize: `calc(${rows} * 1.5em + 1.5rem)` }}
            onInput={take}
            onCompositionStart={() => (busy.current = true)}
            onCompositionEnd={() => {
                busy.current = false;
                take();
            }}
            onKeyDown={(event) => {
                if (!(event.ctrlKey || event.metaKey) || event.altKey) return;
                const key = event.key.toLowerCase();
                const undo = key === 'z' && !event.shiftKey;
                if (!undo && key !== 'y' && !(key === 'z' && event.shiftKey)) return;
                event.preventDefault();
                undo ? back('back', 'again') : back('again', 'back');
            }}
        />
    );
}
