import { useEffect, useRef, useState, type ReactNode } from 'react';
import { TextArea } from '@pterodactyl/sdk';
import { Field, type FieldHandle } from './Field';
import { COLOURS, LOOKS, STYLES, VALUES } from './writing';
import { useWords } from './words';

interface Props {
    id: string;
    label: string;
    value: string;
    rows: number;
    disabled: boolean;
    values?: readonly (typeof VALUES)[number][];
    wrong?: string | null;
    help?: ReactNode;
    change: (value: string) => void;
}

/** A text with colours. Codes are only seen by who asks for them. */
export function Writer({ id, label, value, rows, disabled, values = VALUES, wrong, help, change }: Props) {
    const { t } = useWords();
    const box = useRef<HTMLTextAreaElement>(null);
    const field = useRef<FieldHandle>(null);
    const [codes, setCodes] = useState(false);
    const put = (what: string) => {
        const area = box.current;
        const from = area?.selectionStart ?? value.length;
        const to = area?.selectionEnd ?? value.length;
        change(value.slice(0, from) + what + value.slice(from, to) + value.slice(to));
        requestAnimationFrame(() => {
            area?.focus();
            area?.setSelectionRange(from + what.length, to + what.length);
        });
    };

    const colour = (code: string, colour: string) => (codes ? put(`§${code}`) : field.current?.look({ colour }));

    return (
        <div className='motdx-writer'>
            <div className='motdx-writer-top'>
                {codes ? (
                    <label className='motdx-name' htmlFor={id}>
                        {label}
                    </label>
                ) : (
                    <span className='motdx-name' onClick={() => document.getElementById(id)?.focus()}>
                        {label}
                    </span>
                )}
                {!disabled && (
                    <button type='button' className='motdx-link' aria-pressed={codes} onClick={() => setCodes(!codes)}>
                        {t(codes ? 'hide_codes' : 'show_codes')}
                    </button>
                )}
            </div>
            {!codes && <Field id={id} label={label} value={value} rows={rows} disabled={disabled} wrong={!!wrong} handle={field} change={change} />}
            {codes && <TextArea id={id} ref={box} dir='auto' rows={rows} spellCheck={false} value={value} disabled={disabled} $hasError={!!wrong} aria-invalid={!!wrong} aria-describedby={`${id}-help`} onChange={(event) => change(event.currentTarget.value.replace(/\r/g, ''))} />}
            {!disabled && (
                <div className='motdx-codes'>
                    <div className='motdx-colours' role='group' aria-label={t('colours')}>
                        {COLOURS.map(([code, hex]) => (
                            <button key={code} type='button' className='motdx-colour' title={codes ? `§${code}` : undefined} aria-label={t(`named.${code}`)} onClick={() => colour(code, hex)}>
                                <span style={{ background: hex }} />
                            </button>
                        ))}
                    </div>
                    <div className='motdx-chips'>
                        <OwnColour put={(hex) => colour(hex, hex)} />
                        {STYLES.map((code) => (
                            <button key={code} type='button' className='motdx-chip' data-style={code} title={codes ? `§${code}` : undefined} onClick={() => (codes ? put(`§${code}`) : field.current?.look(code === 'r' ? null : { [LOOKS[code]]: true }))}>
                                {t(`style.${code}`)}
                            </button>
                        ))}
                    </div>
                    <div className='motdx-chips' role='group' aria-label={t('values')}>
                        {values.map((name) => (
                            <button key={name} type='button' className='motdx-chip' title={`{${name}}`} onClick={() => (codes ? put(`{${name}}`) : field.current?.insert(`{${name}}`))}>
                                {t(`value.${name}`)}
                            </button>
                        ))}
                    </div>
                </div>
            )}
            <div id={`${id}-help`} className='motdx-help'>
                {!disabled && !codes && <p>{t('mark_first')}</p>}
                {wrong ? <p className='motdx-wrong'>{wrong}</p> : help}
            </div>
        </div>
    );
}

/** React tells of every colour on the way; the browser's own event comes once, when one is chosen. */
function OwnColour({ put }: { put: (what: string) => void }) {
    const { t } = useWords();
    const box = useRef<HTMLInputElement>(null);
    const last = useRef(put);
    last.current = put;
    useEffect(() => {
        const input = box.current!;
        const chosen = () => last.current(input.value);
        input.addEventListener('change', chosen);
        return () => input.removeEventListener('change', chosen);
    }, []);
    return (
        <label className='motdx-chip'>
            {t('own_colour')}
            <input ref={box} type='color' defaultValue='#ff8800' />
        </label>
    );
}
