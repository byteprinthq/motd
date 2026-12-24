import { useEffect, useState } from 'react';
import { wakes, type Look, type Page, type State } from './api';
import { fill, LONGEST, plain, rows, type Piece } from './writing';
import { useWords } from './words';

export function Coloured({ text, most, usual }: { text: string; most: number; usual: string }) {
    return rows(text, most).map((line, n) => (
        <p key={n} dir='ltr'>
            <bdi>
                {line.map((one, m) => (
                    <span key={m} style={{ color: one.colour ?? usual, fontWeight: one.bold ? 700 : undefined, fontStyle: one.italic ? 'italic' : undefined, textDecoration: decoration(one) }}>
                        {one.odd ? <Odd text={one.text} /> : one.text}
                    </span>
                ))}
            </bdi>
            {line.length === 0 && '\u00a0'}
        </p>
    ));
}

/** The game gets no more of a line than this. */
const cut = (line: string) => [...line].slice(0, 100).join('');

const decoration = (one: Piece) => [one.under && 'underline', one.strike && 'line-through'].filter(Boolean).join(' ') || undefined;

/** Letters that never stand still. Without motion they are only strange. */
function Odd({ text }: { text: string }) {
    const [turn, setTurn] = useState(0);
    useEffect(() => {
        if (window.matchMedia('(prefers-reduced-motion: reduce)').matches) return;
        const timer = setInterval(() => setTurn((one) => one + 1), 90);
        return () => clearInterval(timer);
    }, []);
    const signs = 'aekmnrsuvxz023456789ABCDEFHKLMNPRSTUXYZ';
    return <span aria-hidden>{[...text].map((sign, n) => (sign === ' ' ? ' ' : signs[(n * 7 + turn * (n + 3)) % signs.length])).join('')}</span>;
}

/** One server in the list of the game, and the page after "Join". Drawn by us, with the same rules for what stands where. */
export function Preview({ page, state, look }: { page: Page; state: State; look: Look }) {
    const { t, dir } = useWords();
    const values = { ...page.values, player: 'Alex' };
    const usual = page.texts[state].usual;
    const open = state === 'off' && wakes(page);
    let list = fill((look.invites && !open ? null : look.list) ?? usual.list, page.values).split('\n').slice(0, 2).join('\n');
    if (page.lines.list) list = `${list.split('\n')[0]}\n§r${page.lines.list}`;
    const message = (text: string) => fill(text, values) + (page.lines.join ? `\n\n§r${page.lines.join}` : '');
    const join = message(look.join ?? usual.join);
    const who = page.wake.who === 'whitelist' ? 'whitelist' : 'everybody';
    // What is in the way for some minutes only matters while the server is off.
    const closed = state === 'off' && (!open || page.now === 'off' || page.now === 'unknown') && (page.plan.wake || look.invites) ? page.closed : null;
    const hover = [...look.hover.slice(0, LONGEST.hoverLines).map((line) => cut(fill(line, page.values))), ...(page.lines.hover ? [page.lines.hover] : [])];
    const version = plain(fill(look.version, page.values)).trim();
    const picture = look.icon === 'none' ? undefined : page.pictures[look.icon === 'own' ? state : 'server'];

    return (
        <section className='motdx-preview' aria-label={t('preview')}>
            <h3 className='motdx-sub'>{t('preview')}</h3>
            <div className='motdx-game' key={state}>
                <div className='motdx-entry' dir='ltr' role='img' aria-label={t('preview_list', { text: plain(list) })}>
                    {picture ? <img src={`data:image/png;base64,${picture}`} alt='' width={64} height={64} /> : <span className='motdx-noicon' />}
                    <div className='motdx-entry-text'>
                        <div className='motdx-entry-top' dir='ltr'>
                            <p className='motdx-entry-name' dir='ltr'>
                                <bdi dir={dir}>{t('preview_own')}</bdi>
                            </p>
                            {version ? (
                                <p className='motdx-entry-version'>{version}</p>
                            ) : (
                                <p className='motdx-entry-count'>
                                    {look.online}/{look.max}
                                </p>
                            )}
                            <svg className='motdx-entry-bars' viewBox='0 0 20 14' aria-hidden data-odd={version ? '' : undefined}>
                                {[2, 5, 8, 11, 14].map((high, n) => (
                                    <rect key={high} x={n * 4} y={14 - high} width={3} height={high} rx={0.75} />
                                ))}
                            </svg>
                        </div>
                        <div className='motdx-entry-lines'>
                            <Coloured text={list} most={2} usual='#aaaaaa' />
                        </div>
                    </div>
                </div>
                {hover.length > 0 && (
                    <div className='motdx-hover'>
                        <p className='motdx-game-label'>{t('preview_hover')}</p>
                        <div className='motdx-tip' dir='ltr'>
                            <Coloured text={hover.join('\n')} most={11} usual='#ffffff' />
                        </div>
                    </div>
                )}
                {open && <Joining label={t(`case.starts_${who}`)} text={message(page.wake.say ?? page.wake.usual)} />}
                <Joining label={t(open ? `case.stays_${who}` : 'join')} text={join} />
            </div>
            {closed && (
                <p className='motdx-help'>
                    {t(`closed.${closed}`)} {look.invites && t('case.list')}
                </p>
            )}
        </section>
    );
}

function Joining({ label, text }: { label: string; text: string }) {
    const { t } = useWords();
    return (
        <div className='motdx-joining' role='img' aria-label={`${label} ${t('preview_join', { text: plain(text) })}`}>
            <p className='motdx-game-label'>{label}</p>
            <div>
                <Coloured text={text} most={8} usual='#ffffff' />
            </div>
        </div>
    );
}
